param(
  [ValidateSet('Backup','Verify','RestoreEmulator')]
  [string]$Mode = 'Backup',
  [string]$ProjectId = 'marshipping-crm-staging',
  [string]$BackupFile
)
$ErrorActionPreference = 'Stop'
$gcloudCommand = Get-Command gcloud.cmd -ErrorAction SilentlyContinue
if (-not $gcloudCommand) { throw 'gcloud.cmd not found in PATH.' }
$gcloud = $gcloudCommand.Source
function Get-AccessToken {
  $t = (& $gcloud auth print-access-token 2>$null | Out-String).Trim()
  if (-not $t) { throw 'Google Cloud authentication unavailable.' }
  return $t
}
function Protect-Backup([string]$PlainText) {
  $secure = ConvertTo-SecureString -String $PlainText -AsPlainText -Force
  return (ConvertFrom-SecureString -SecureString $secure)
}
function Unprotect-Backup([string]$CipherText) {
  $secure = ConvertTo-SecureString -String $CipherText
  $b = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure)
  try { return [Runtime.InteropServices.Marshal]::PtrToStringBSTR($b) }
  finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($b) }
}
function Assert-BackupIntegrity([string]$Path) {
  $manifestPath = "$Path.manifest.json"
  if (-not (Test-Path $manifestPath)) { throw 'Backup manifest is missing.' }
  $manifest = Get-Content -Raw $manifestPath | ConvertFrom-Json
  $actual = (Get-FileHash -Algorithm SHA256 -Path $Path).Hash
  if ($actual -ne $manifest.sha256) { throw 'Backup SHA-256 mismatch.' }
}function Get-CollectionIds([string]$ParentPath, [hashtable]$Headers) {
  $base = "https://firestore.googleapis.com/v1/projects/$ProjectId/databases/(default)/documents"
  if ($ParentPath) { $uri = $base + '/' + $ParentPath + ':listCollectionIds' } else { $uri = $base + ':listCollectionIds' }
  $body = @{ pageSize = 100 } | ConvertTo-Json
  $r = Invoke-RestMethod -Method Post -Uri $uri -Headers $Headers -ContentType 'application/json' -Body $body
  return @($r.collectionIds)
}
function Read-Collection([string]$CollectionPath, [hashtable]$Headers, [System.Collections.Generic.List[object]]$Docs, [System.Collections.Generic.HashSet[string]]$Collections) {
  [void]$Collections.Add($CollectionPath)
  $base = "https://firestore.googleapis.com/v1/projects/$ProjectId/databases/(default)/documents/$CollectionPath"
  $token = $null
  do {
    $uri = "${base}?pageSize=300"
    if ($token) { $uri += "&pageToken=$([uri]::EscapeDataString($token))" }
$r = Invoke-RestMethod -Method Get -Uri $uri -Headers $Headers
    foreach ($d in @($r.documents)) {
      $Docs.Add([ordered]@{ name=$d.name; fields=$d.fields; createTime=$d.createTime; updateTime=$d.updateTime })
      $relative = $d.name -replace '^projects/[^/]+/databases/[^/]+/documents/',''
      foreach ($sub in (Get-CollectionIds -ParentPath $relative -Headers $Headers)) {
        Read-Collection -CollectionPath "$relative/$sub" -Headers $Headers -Docs $Docs -Collections $Collections
      }
    }
    $token = $r.nextPageToken
  } while ($token)
}
if ($Mode -eq 'Backup') {
  $token = Get-AccessToken
  $headers = @{ Authorization = "Bearer $token" }
  $docs = [System.Collections.Generic.List[object]]::new()
  $collections = [System.Collections.Generic.HashSet[string]]::new()
  foreach ($c in (Get-CollectionIds -ParentPath '' -Headers $headers)) {
    Read-Collection -CollectionPath $c -Headers $headers -Docs $docs -Collections $collections
  }
  $payload = [ordered]@{
    format = 'MARSHIPPING-FIRESTORE-DPAPI-v1'
    projectId = $ProjectId
    database = '(default)'
    exportedAtUtc = [DateTime]::UtcNow.ToString('o')
    consistency = 'Logical paginated export; not a transactionally consistent point-in-time snapshot.'
    documentCount = $docs.Count
    collectionCount = $collections.Count
    collections = @($collections | Sort-Object)
    documents = @($docs)
  }
  $json = $payload | ConvertTo-Json -Depth 100 -Compress
  $encrypted = Protect-Backup -PlainText $json
  $dir = Join-Path $env:LOCALAPPDATA "MARSHIPPING-CRM\backups\$ProjectId"
  New-Item -ItemType Directory -Force -Path $dir | Out-Null
  $stamp = [DateTime]::UtcNow.ToString('yyyyMMdd-HHmmss')
  $BackupFile = Join-Path $dir "firestore-$stamp.dpapi"
  [IO.File]::WriteAllText($BackupFile, $encrypted, [Text.Encoding]::UTF8)
  $sha = (Get-FileHash -Algorithm SHA256 -Path $BackupFile).Hash
  $manifest = [ordered]@{ projectId=$ProjectId; backupFile=(Split-Path $BackupFile -Leaf); createdAtUtc=$payload.exportedAtUtc; documentCount=$docs.Count; collectionCount=$collections.Count; sha256=$sha; encryption='Windows DPAPI CurrentUser'; consistency=$payload.consistency }
  $manifest | ConvertTo-Json -Depth 10 | Set-Content -Encoding UTF8 "$BackupFile.manifest.json"
$cutoff = (Get-Date).AddDays(-30)
Get-ChildItem -Path $dir -Filter 'firestore-*.dpapi' -File | Where-Object { $_.LastWriteTime -lt $cutoff } | ForEach-Object { Remove-Item -LiteralPath $_.FullName -Force; Remove-Item -LiteralPath ($_.FullName + '.manifest.json') -Force -ErrorAction SilentlyContinue }
  Write-Output "BACKUP_FILE=$BackupFile"
  Write-Output "DOCUMENTS=$($docs.Count)"
  Write-Output "COLLECTIONS=$($collections.Count)"
  Write-Output "SHA256=$sha"
  Remove-Variable token -ErrorAction SilentlyContinue
}
elseif ($Mode -eq 'Verify') {
  if (-not $BackupFile -or -not (Test-Path $BackupFile)) { throw 'Specify an existing -BackupFile.' }
  Assert-BackupIntegrity -Path $BackupFile
  $encrypted = [IO.File]::ReadAllText($BackupFile)
  $plain = Unprotect-Backup -CipherText $encrypted
  $data = $plain | ConvertFrom-Json
  if ($data.format -ne 'MARSHIPPING-FIRESTORE-DPAPI-v1' -or $data.projectId -ne $ProjectId) { throw 'Backup format or project mismatch.' }
  if ($data.documentCount -ne $data.documents.Count) { throw 'Backup document count mismatch.' }
  Write-Output "VERIFY=PASS"
  Write-Output "PROJECT=$($data.projectId)"
  Write-Output "DOCUMENTS=$($data.documentCount)"
  Write-Output "COLLECTIONS=$($data.collectionCount)"
}
elseif ($Mode -eq 'RestoreEmulator') {
  if (-not $BackupFile -or -not (Test-Path $BackupFile)) { throw 'Specify an existing -BackupFile.' }
  Assert-BackupIntegrity -Path $BackupFile
  $encrypted = [IO.File]::ReadAllText($BackupFile)
  $plain = Unprotect-Backup -CipherText $encrypted
  $data = $plain | ConvertFrom-Json
  if ($data.format -ne 'MARSHIPPING-FIRESTORE-DPAPI-v1' -or $data.projectId -ne $ProjectId) { throw 'Backup format or project mismatch.' }
  $restored = 0
  foreach ($d in $data.documents) {
    $relative = $d.name -replace '^projects/[^/]+/databases/[^/]+/documents/',''
    $uri = "http://127.0.0.1:8180/v1/projects/demo-marshipping-crm/databases/(default)/documents/$relative"
    $body = @{ fields = $d.fields } | ConvertTo-Json -Depth 100 -Compress
    Invoke-RestMethod -Method Patch -Uri $uri -Headers @{Authorization='Bearer owner'} -ContentType 'application/json' -Body $body | Out-Null
    $check = Invoke-RestMethod -Method Get -Uri $uri -Headers @{Authorization='Bearer owner'}
    if (-not $check.name) { throw "Restore verification failed: $relative" }
    $restored++
  }
  if ($restored -ne $data.documentCount) { throw 'Restored document count mismatch.' }
  Write-Output "RESTORE_EMULATOR=PASS"
  Write-Output "RESTORED_DOCUMENTS=$restored"
  Write-Output "SOURCE_PROJECT=$($data.projectId)"
  Write-Output 'TARGET=local Firestore Emulator only'
}
