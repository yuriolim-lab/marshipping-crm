# MARSHIPPING CRM — Relatório de segurança e validação RC1

- **Data:** 20 de Dezembro de 2026
- **Branch:** `audit-remediation`
- **Projecto de teste:** `demo-marshipping-crm`
- **Estado:** RC1 em preparação — aprovação de produção pendente

## 1. Ambiente de validação

| Componente | Versão / configuração |
|---|---|
| Sistema | Windows x64 |
| Java | Microsoft OpenJDK 21.0.13.1 LTS |
| Node.js | 25.6.0 |
| npm | 11.8.0 |
| Firebase CLI | 15.40.0 |
| Firebase JS SDK (testes) | 13.5.1 |
| @firebase/rules-unit-testing | 6.0.0 |
| Playwright | 1.66.1 |
| Google Chrome | 159.0.8154.107 |
| Project ID do emulador | `demo-marshipping-crm` |
| Firestore Emulator | `127.0.0.1:8180` |
| Auth Emulator | `127.0.0.1:9199` |

O Firebase CLI foi actualizado de 14.22.0 para 15.40.0. O JDK 21 continua a executar os emuladores. O CLI 15 emite um aviso de compatibilidade futura relacionado com o CLI 16 e Java 25; a actualização major não foi aplicada.

## 2. Isolamento de produção

- Todos os testes usam `--project demo-marshipping-crm`.
- O modo emulador da aplicação exige `?emulator=1`, hostname local e Project ID de demonstração.
- A configuração local `firebase-config.js` contém apenas valores fictícios e permanece excluída do Git.
- Não foram utilizadas credenciais reais nem contas reais de utilizadores.
- Não foi executado `firebase deploy`.
- Não houve merge para `main`, publicação do site ou alteração do Firebase real.

## 3. Resultado consolidado dos testes

| Suite | Testes | Aprovados | Falhas |
|---|---:|---:|---:|
| Verificações estáticas | 18 | 18 | 0 |
| Firestore Security Rules Emulator | 10 | 10 | 0 |
| Integração funcional em Chrome | 11 | 11 | 0 |
| **Total** | **39** | **39** | **0** |

Comando de reprodução: `npm run test:all`. A execução consolidada terminou com código de saída 0. As mensagens `PERMISSION_DENIED` observadas nos testes de regras são tentativas negativas intencionais e foram aprovadas.

## 4. Recuperação de palavra-passe

Foi acrescentada a opção **“Esqueceu a palavra-passe?”** no ecrã de autenticação, utilizando `sendPasswordResetEmail` do Firebase Authentication.

O teste funcional:
1. Regista um utilizador de teste.
2. Solicita a recuperação pela interface.
3. Confirma que o Auth Emulator emitiu um código `PASSWORD_RESET`.
4. Resgata o código com uma nova palavra-passe.
5. Confirma que a nova credencial permite autenticação.

O utilizador recebe uma mensagem genérica, evitando revelar se um endereço está ou não registado. O envio real de email, domínio, remetente, modelos e configurações de produção ainda requerem validação no projecto Firebase real ou num projecto de staging.

## 5. Auditoria e integridade

- As alterações de tarefas, projectos, relatórios e perfis administrativos são gravadas na mesma operação Firestore `writeBatch` que cria o respectivo evento de auditoria.
- A operação principal não é confirmada se a gravação do evento de auditoria falhar.
- As regras validam os campos obrigatórios, os campos permitidos, o utilizador autor e a lista de tipos de evento autorizados.
- Os registos de auditoria não podem ser actualizados nem eliminados pelo cliente.
- Os testes cobrem autor, estrutura, tipo de evento, leitura por gestor e imutabilidade.

**Limitação residual importante:** os eventos ainda são produzidos pelo cliente autenticado. As regras limitam a estrutura, a autoria e a lista de tipos, mas não provam de forma independente que cada evento corresponde a uma acção de negócio legítima. Para trilho forense de nível empresarial, recomenda-se migrar eventos críticos para Cloud Functions ou outro backend confiável com Admin SDK, identidade de serviço e monitorização. Esta capacidade não existe ainda neste repositório.

## 6. Tratamento das vulnerabilidades

| Auditoria | Resultado |
|---|---:|
| Auditoria inicial completa | 22 vulnerabilidades: 15 moderadas, 6 altas, 1 crítica |
| Após Firebase CLI 15.40.0 e correcções compatíveis | 14 vulnerabilidades: 13 moderadas, 1 alta |
| Após override controlado de `tar` para `^8.1.10` | **13 moderadas, 0 altas, 0 críticas** |
| `npm audit --omit=dev` | **0 vulnerabilidades** |

O override de `tar` foi validado pela execução completa das suites, incluindo arranque dos emuladores e integração funcional. Não foi utilizado `npm audit fix --force`.

As 13 vulnerabilidades moderadas restantes são transitivas do conjunto de ferramentas de desenvolvimento, principalmente da cadeia Firebase CLI. As correcções indicadas pelo npm exigem Firebase CLI 16.0.1, uma actualização major. Essa migração fica pendente de validação própria de compatibilidade Java/Node e dos emuladores. Não se declara risco zero.

## 7. Compatibilidade do ambiente

- Node.js utilizado: 25.6.0.
- Uma dependência transitiva (`superstatic`) declara suporte para Node 20, 22 e 24, emitindo aviso de engine com Node 25.
- Recomenda-se padronizar a estação de desenvolvimento em Node.js 22 LTS e repetir a suite antes da publicação.
- O JDK 21 funciona com o Firebase CLI 15.40.0 usado nesta RC1. A futura migração para Firebase CLI 16 deverá ser tratada como alteração separada e validada com a versão Java exigida nessa altura.

## 8. Critérios de aceitação RC1

| Critério | Estado |
|---|---|
| Registo e aprovação de utilizadores | PASS |
| Login de utilizador pendente/inactivo bloqueado | PASS |
| Recuperação de palavra-passe no emulador | PASS |
| Projectos, tarefas, relatórios e KPIs | PASS |
| Regras de acesso e separação de papéis | PASS |
| Auditoria atómica nos fluxos cobertos | PASS |
| Auditoria imutável e tipos permitidos | PASS |
| Testes funcionais sem erros JS não tratados | PASS |
| Vulnerabilidades altas/críticas conhecidas | PASS — zero após correcção |
| Vulnerabilidades moderadas transitivas | PENDENTE — 13 |
| Auditoria forense server-side | PENDENTE |
| Validação em projecto Firebase de staging | PENDENTE |
| Verificação de email de recuperação em ambiente real | PENDENTE |
| Normalização para Node.js LTS | PENDENTE |

**Decisão:** RC1 tecnicamente preparada para revisão controlada, mas ainda não aprovada para produção. As pendências acima devem ser aceites formalmente ou resolvidas antes do GO-LIVE.

## 9. Reprodução dos testes

Pré-requisitos: Node.js, npm, JDK compatível com o Firebase CLI e Google Chrome.

```powershell
npm install
npm run test:static
npm run test:rules
npm run test:functional
npm run test:all
npm audit
npm audit --omit=dev
```

O teste funcional cria automaticamente uma configuração fictícia local quando necessário e arranca os emuladores. Não utiliza o Firebase de produção.

## 10. Estado da publicação

**Não publicado. Não houve merge para `main`. Não foi executado deploy. Não foram alterados dados reais.**

A publicação só poderá avançar após revisão e autorização expressa, seguindo o procedimento descrito em `RELEASE-CANDIDATE-1.md`.
