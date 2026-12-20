# MARSHIPPING CRM — Relatório de testes de segurança Firestore

**Data:** 20 de Dezembro de 2026
**Branch:** `audit-remediation`
**Base de código:** clone local isolado de `yuriolim-lab/marshipping-crm`

## 1. Ambiente utilizado

| Componente | Versão / configuração |
|---|---|
| Sistema | Windows 10 x64 |
| Java | Microsoft OpenJDK 21.0.13.1 LTS |
| Node.js | 25.6.0 |
| npm | 11.8.0 |
| Firebase CLI | 14.22.0 |
| Firebase JS SDK | 13.5.1 |
| @firebase/rules-unit-testing | 6.0.0 |
| Project ID do emulador | `demo-marshipping-crm` |
| Firestore Emulator | `127.0.0.1:8180` |
| Auth Emulator | `127.0.0.1:9199` |

O Firebase CLI 16.0.1 foi inicialmente instalado, mas recusou arrancar com JDK 21 por exigir Java 25. Foi substituído por Firebase CLI 14.22.0, que permitiu iniciar os emuladores com o JDK 21 instalado. A porta 8080 estava ocupada por um serviço local (`AgentService.exe`); a configuração do emulador foi ajustada para a porta 8180. A porta Auth foi definida como 9199.

## 2. Isolamento e protecção de produção

- Os testes foram executados com `--project demo-marshipping-crm`.
- O Firebase CLI identificou o projecto como **demo project** e informou que tentativas de acesso a serviços não emulados falhariam.
- O teste utilizou Firestore Emulator e Auth Emulator locais.
- Não foi utilizado o Project ID real `marshipping-crm`.
- Não foi utilizada configuração Web real nem credencial de serviço.
- Não foi executado `firebase deploy`.
- Não foram alterados dados Firebase de produção nem a branch `main`.

## 3. Resultados dos testes de autorização

| # | Cenário | Resultado |
|---:|---|---|
| 1 | Utilizador não autenticado não lê dados privados | PASS |
| 2 | Auto-registo apenas como membro pendente; sem auto-aprovação ou elevação de papel | PASS |
| 3 | Perfil pendente/inactivo não lê projectos nem tarefas | PASS |
| 4 | Membro activo lê apenas tarefas atribuídas | PASS |
| 5 | Membro actualiza apenas campos de progresso permitidos | PASS |
| 6 | Manager administra projectos/tarefas, mas não aprova utilizadores | PASS |
| 7 | Apenas admin aprova/promove utilizadores; não elimina o próprio perfil | PASS |
| 8 | Utilizador altera apenas o próprio nome, não o papel nem o estado activo | PASS |
| 9 | Relatórios pertencem ao utilizador autenticado e a tarefa atribuída | PASS |
| 10 | Audit logs são criados pelo próprio, lidos por manager/admin e imutáveis | PASS |

**Resultado final:** 10 testes executados, 10 aprovados, 0 falhas. Na execução consolidada, duração do conjunto de testes: aproximadamente 4,35 segundos. Processo de execução terminado com código de saída 0.

As mensagens `PERMISSION_DENIED` no log correspondem às tentativas negativas deliberadas dos testes (operações que as regras devem bloquear). Não representam falhas de teste.

## 4. Resultado dos testes estáticos

Os 10 controlos estáticos anteriores foram mantidos e estão disponíveis em `security-static-tests.cjs`. O script verifica o fluxo de registo pendente, rejeição de perfis inexistentes/inactivos, restrições de actualização, imutabilidade dos audit logs e ligação de relatórios a tarefas atribuídas. Os 10 controlos estáticos também passaram na execução consolidada.

## 5. Observações e limitações

- A execução valida as regras Firestore no emulador; não equivale a um teste de integração com o Firebase real.
- O Auth Emulator foi iniciado, mas a autenticação dos testes de regras foi simulada por `authenticatedContext` do pacote Rules Unit Testing. Não foi testado o fluxo completo de login/registo através do serviço Auth Emulator.
- O ambiente local usa Node.js 25.6.0. Algumas dependências transitivas emitiram avisos de compatibilidade/depreciação durante a instalação; apesar disso, o Firebase CLI e os testes terminaram com sucesso. Recomenda-se usar uma versão LTS do Node.js suportada pelas dependências na configuração futura de CI.
- A instalação das dependências de desenvolvimento reportou 22 vulnerabilidades no conjunto de ferramentas (15 moderadas, 6 altas e 1 crítica). A verificação `npm audit --omit=dev` encontrou **0 vulnerabilidades nas dependências de produção**. As dependências de desenvolvimento devem ser revistas antes de transformar este ambiente numa ferramenta de CI; não foi executado `npm audit fix --force` nem feita actualização automática potencialmente disruptiva.
- Nenhuma regra foi alterada em resposta a estes testes, porque os 10 cenários definidos passaram.

## 6. Estado da publicação

**Sem deploy. Sem merge para `main`. Sem alterações no Firebase real.**

As configurações, dependências e testes deste relatório pertencem apenas ao clone de trabalho da branch `audit-remediation`.
