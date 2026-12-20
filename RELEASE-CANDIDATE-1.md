# MARSHIPPING CRM — Release Candidate 1 (RC1)

**Branch de trabalho:** `audit-remediation`  
**Repositório:** `yuriolim-lab/marshipping-crm`  
**Estado:** Preparada para revisão técnica — NÃO PUBLICAR  
**Ambiente de teste:** `demo-marshipping-crm`

## 1. Objectivo e limites

Esta RC1 consolida a revisão de código, recuperação de palavra-passe, segurança das regras Firestore, operações de auditoria, dependências de desenvolvimento e procedimento de publicação.

Esta versão é uma candidata de revisão. Não autoriza:
- merge para `main`;
- deploy de Firestore Rules;
- publicação do frontend;
- ligação a dados de produção;
- migração de dados ou utilizadores.

## 2. Conteúdo incluído

- Recuperação de palavra-passe via Firebase Authentication.
- Teste de recuperação com emissão e resgate de código no Auth Emulator.
- Escritas atómicas de dados de negócio e eventos de auditoria.
- Validação da estrutura e lista de tipos dos eventos de auditoria.
- Imutabilidade dos audit logs nas regras Firestore.
- Actualização do Firebase CLI para 15.40.0.
- Correcções compatíveis de dependências e override de `tar` para `^8.1.10`.
- Testes estáticos, regras e browser end-to-end.
- Relatório de segurança actualizado em `SECURITY-TEST-RESULTS.md`.

## 3. Critérios de entrada/saída

| Área | Resultado actual |
|---|---|
| Testes estáticos | 18/18 aprovados |
| Regras Firestore | 10/10 aprovadas |
| Fluxo funcional | 11/11 aprovados |
| Total | 39/39 aprovados |
| Vulnerabilidades de produção | 0 |
| Vulnerabilidades dev moderadas | 13 |
| Vulnerabilidades dev altas/críticas | 0 |
| Recuperação de palavra-passe no emulador | Aprovada |
| Escritas de auditoria atómicas nos fluxos cobertos | Aprovadas |
| Auditoria server-side confiável | Pendente |
| Staging Firebase real | Pendente |
| Email de recuperação em ambiente real | Pendente |
| Node.js LTS padronizado | Pendente |

**Estado de decisão:** RC1 preparada para revisão, ainda não é GO-LIVE. As vulnerabilidades moderadas e as pendências server-side/staging precisam de resolução ou aceitação formal de risco.

## 4. Revisão final antes de qualquer publicação

- [ ] Confirmar que a branch de trabalho é `audit-remediation`.
- [ ] Confirmar que a working tree está limpa após o commit RC1.
- [ ] Rever o diff completo face a `main`.
- [ ] Rever `SECURITY-TEST-RESULTS.md` e aceitar formalmente os riscos residuais.
- [ ] Confirmar a versão Node.js LTS a adoptar e repetir todos os testes nesse runtime.
- [ ] Rever a compatibilidade do Firebase CLI e JDK.
- [ ] Confirmar configuração de email, domínio, remetente e templates de recuperação no projecto de staging.
- [ ] Criar projecto Firebase de staging separado, sem reutilizar o projecto de produção.
- [ ] Aplicar regras e executar testes/smoke tests em staging.
- [ ] Validar perfis reais de teste: admin, manager, member e utilizador pendente.
- [ ] Rever backup/export e plano de reversão.
- [ ] Obter autorização escrita do responsável antes de qualquer deploy.

## 5. Procedimento de publicação — não executar nesta fase

### Fase A — Congelamento da versão

1. Confirmar commit RC1 e hash.
2. Confirmar branch remota sincronizada.
3. Criar tag de pré-lançamento apenas após aprovação da revisão, por exemplo `rc1-review`.
4. Guardar relatório de testes e auditoria de dependências associados ao hash.

### Fase B — Preparação de staging

1. Criar/confirmar um projecto Firebase de staging separado.
2. Configurar Authentication e Firestore com credenciais próprias de staging.
3. Configurar o remetente e domínio de email de recuperação.
4. Injectar a configuração de staging fora do repositório; nunca commitar chaves privadas ou service accounts.
5. Executar `npm ci`, `npm run test:all`, `npm audit` e `npm audit --omit=dev`.
6. Aplicar regras apenas no projecto de staging e realizar smoke tests.
7. Verificar auditoria, recuperação de palavra-passe, autorização e fluxos de trabalho.

### Fase C — Preparação de produção

1. Obter aprovação formal para janela de publicação.
2. Confirmar o Project ID real `marshipping-crm` e a aplicação Web correspondente no Firebase Console.
3. Exportar/backup de Firestore e documentar a estratégia de recuperação.
4. Guardar a versão actual das Firestore Rules e o commit da aplicação actualmente publicado.
5. Rever novamente as regras com o conjunto real de perfis e dados.
6. Confirmar que nenhuma configuração de emulador ou staging está incluída na build de produção.

### Fase D — Publicação controlada

O repositório actualmente contém configuração de emuladores e regras Firestore; não tem ainda um alvo de Firebase Hosting definido. O método de publicação do frontend (GitHub Pages ou Firebase Hosting) tem de ser formalmente escolhido e configurado antes do lançamento.

Quando houver autorização explícita, executar apenas o alvo aprovado. Exemplo de comando para regras Firestore — **não executar sem aprovação**:

```powershell
firebase deploy --only firestore:rules --project marshipping-crm
```

A publicação do frontend deve ser tratada separadamente, depois de definido o destino de hosting e validado o artefacto final.

### Fase E — Verificação pós-publicação

- [ ] Login administrativo e logout.
- [ ] Registo de colaborador e bloqueio enquanto pendente.
- [ ] Aprovação e alteração de papel por administrador.
- [ ] Recuperação de palavra-passe com email real.
- [ ] Criação/atribuição/execução/validação de tarefa.
- [ ] Submissão e leitura de relatórios.
- [ ] Verificação de KPIs.
- [ ] Verificação de eventos de auditoria.
- [ ] Confirmação de ausência de erros de consola.
- [ ] Confirmação de ausência de acesso indevido entre papéis.

## 6. Plano de reversão

**Reversão de aplicação**
1. Identificar o último commit de produção conhecido como bom.
2. Reverter o frontend para esse artefacto/commit através do mecanismo de hosting escolhido.
3. Confirmar login, acesso e operações básicas.

**Reversão de Firestore Rules**
1. Recuperar o ficheiro de regras previamente guardado.
2. Rever a alteração e obter autorização de reversão.
3. Publicar a versão anterior no projecto correcto.
4. Executar testes de acesso pós-reversão.

**Dados**
- Não usar rollback de código como substituto de recuperação de dados.
- Se houver alteração de dados, executar o procedimento de recuperação a partir do backup validado, com reconciliação e registo de auditoria.

## 7. Riscos residuais conhecidos

1. Permanecem 13 vulnerabilidades moderadas em dependências transitivas de desenvolvimento. A correcção integral actualmente indicada pelo npm exige uma actualização major do Firebase CLI.
2. A dependência `superstatic` emite aviso de engine com Node 25.6.0; padronizar Node 22 LTS e repetir testes.
3. A auditoria é atómica e imutável no cliente, mas eventos críticos devem migrar para backend confiável/Cloud Functions antes de exigir valor forense.
4. A recuperação de palavra-passe foi testada no Auth Emulator; o envio real de email e a configuração de produção não foram testados.
5. Não existe alvo de hosting definido no repositório.

## 8. Registo de autorização

- Revisão técnica: pendente.
- Aceitação dos riscos residuais: pendente.
- Autorização de merge: não concedida.
- Autorização de deploy: não concedida.
- Autorização de publicação frontend: não concedida.

**Regra operacional:** nenhum merge, deploy ou publicação deve ser iniciado sem pedido e autorização expressos do responsável.
