# MARSHIPPING CRM RC2 — Relatório de validação em staging

**Data:** 21-12-2026  
**Projecto Firebase:** `marshipping-crm-staging` (`579636428790`)  
**Branch:** `rc2-foundation`  
**Estado:** validação técnica parcial concluída; aceitação operacional admin/gestor pendente.

## 1. Isolamento e publicação

- As regras Firestore RC2 foram compiladas e publicadas exclusivamente em `marshipping-crm-staging`.
- A aplicação RC2 foi publicada no canal temporário `rc2-validation`, com expiração em 28-12-2026.
- URL de validação: https://marshipping-crm-staging--rc2-validation-m9jete9k.web.app
- O canal `live` do staging não foi substituído. A publicação de produção (`marshipping-crm`) não foi executada.
- O preview publica apenas quatro ficheiros: `index.html`, `app.js`, `styles.css` e `firebase-config.js`. O endpoint de `node_modules` devolve 404.
- Verificações HTTP do preview: página e três activos da aplicação devolvem 200; não foi encontrada configuração do emulador no `firebase-config.js` publicado.

## 2. Preservação de dados

Antes dos testes foi guardada uma cópia JSON dos documentos Firestore existentes em:

`%LOCALAPPDATA%\MARSHIPPING-CRM\staging-backups\firestore-staging-before-rc2-validation.json`

Inventário capturado: 19 documentos — `users` 3, `projects` 3, `tasks` 3, `auditLogs` 10; as seis colecções comerciais estavam vazias no momento da cópia. A cópia inclui os documentos existentes e o perfil sintético inactivo criado durante o teste de registo.

A cópia é um snapshot manual local, não um backup gerido pelo serviço Firestore.

## 3. Autenticação e permissões observadas em staging

- Registo pela interface: concluído; o perfil foi criado como `member` com `active=false`.
- A aplicação encerrou a sessão após o registo.
- Tentativa de início de sessão com a conta pendente: recusada, com a mensagem de aguardar aprovação.
- A área privada não foi aberta; não ocorreram erros JavaScript no navegador.
- Um perfil sintético pendente permanece no projecto staging como evidência do teste. Não tem acesso activo.

A autenticação e os fluxos de administrador/gestor para aprovação e módulos comerciais foram exercitados integralmente na bateria local com Firebase Emulator. Ainda não foi possível repetir esses fluxos com sessões de administrador e gestor reais no preview de staging, porque não foram disponibilizadas credenciais de teste para essas duas contas. Não foram solicitadas nem utilizadas palavras-passe de produção.

## 4. Regras Firestore e contratos

- As regras RC2 compilaram e foram publicadas em staging.
- Os testes locais cobrem registo pendente, acesso por função, tarefas atribuídas, transacções de numeração, aprovação de projectos em duas etapas, seis módulos comerciais, proveniência imutável, aprovação de ofertas, restrições de documentos e logs de auditoria append-only.
- Foram reforçadas as regras de actualização de oportunidades/ofertas, as transições de aprovação e os metadados de documentos. A actualização de metadados de documentos fica bloqueada até existir um serviço privado de ficheiros devidamente validado.

## 5. Recuperação de dados

- Foi executado um ensaio com um documento sintético isolado: criar, exportar para JSON, eliminar, restaurar a partir da cópia, verificar o conteúdo e eliminar novamente. Resultado: **PASS**.
- O documento sintético foi removido no final do ensaio.
- A cópia de staging com 19 documentos foi preservada localmente.
- O Firestore staging não tem backups geridos nem schedules configurados; Point-in-Time Recovery (PITR) está desactivado.

**Implicação:** a recuperação manual de um documento sintético foi demonstrada, mas ainda não existe uma política automática de backup/retention/restore para operação real. Não foi activado qualquer serviço adicional ou potencialmente pago.

## 6. Testes locais finais e dependências

Após o reforço das regras, a bateria completa `npm run test:all` terminou com sucesso:

| Suite | Resultado |
|---|---:|
| Testes estáticos de segurança | 26/26 |
| Testes de regras Firestore | 13/13 |
| Testes funcionais no navegador | 19/19 |
| **Total** | **58/58** |

`npm audit` completo: 0 vulnerabilidades (0 low, 0 moderate, 0 high, 0 critical).

## 7. Bloqueios antes da aceitação e produção

1. Executar no preview os fluxos autenticados com contas de teste `admin` e `manager`: criação de projecto, aprovação em duas etapas, seis módulos comerciais, permissões de membro e auditoria.
2. Definir e aprovar uma política de backups geridos, retenção e recuperação. Neste momento não existem backups/schedules e PITR está desactivado. A escolha deve respeitar a restrição de não contratar serviços/custos sem autorização.
3. Só após a aceitação formal de staging preparar merge para a branch de produção e plano de publicação/rollback.

**Produção e dados de produção permanecem intactos.** Este relatório não constitui autorização de publicação em produção.
