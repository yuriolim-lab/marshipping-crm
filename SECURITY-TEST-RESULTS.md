# MARSHIPPING CRM — Relatório de segurança, integração e validação funcional

**Data:** 20 de Dezembro de 2026
**Branch:** `audit-remediation`
**Projecto de teste:** `demo-marshipping-crm`
**Base de código:** clone local isolado de `yuriolim-lab/marshipping-crm`

## 1. Ambiente utilizado

| Componente | Versão / configuração |
|---|---|
| Sistema | Windows 10 x64 |
| Java | Microsoft OpenJDK 21.0.13.1 LTS |
| Node.js | 25.6.0 |
| npm | 11.8.0 |
| Firebase CLI | 14.22.0 |
| Firebase JS SDK (testes) | 13.5.1 |
| @firebase/rules-unit-testing | 6.0.0 |
| Playwright | 1.66.1 |
| Google Chrome | 159.0.8154.107 |
| Project ID do emulador | `demo-marshipping-crm` |
| Firestore Emulator | `127.0.0.1:8180` |
| Auth Emulator | `127.0.0.1:9199` |

O Firebase CLI 16.0.1 foi inicialmente instalado, mas recusou arrancar com JDK 21 por exigir Java 25. Foi substituído por Firebase CLI 14.22.0, compatível com o JDK 21 instalado. A porta 8080 estava ocupada por um serviço local (`AgentService.exe`); a configuração do Firestore Emulator utiliza a porta 8180.

## 2. Isolamento e protecção de produção

- Todos os testes foram executados com `--project demo-marshipping-crm`.
- O Firebase CLI identificou o projecto como **demo project** e informou que tentativas de acesso a serviços não emulados falhariam.
- O Auth Emulator e o Firestore Emulator foram utilizados para os fluxos de autenticação e persistência.
- O modo de emulador na aplicação exige simultaneamente o parâmetro `?emulator=1`, hostname local (`localhost` ou `127.0.0.1`) e Project ID `demo-marshipping-crm`.
- O ficheiro `firebase-config.js` local contém apenas valores fictícios e está excluído do Git por `.gitignore`.
- Não foi utilizado o Project ID real `marshipping-crm`, configuração Web real ou credencial de serviço.
- Não foi executado `firebase deploy`.
- Não foram alterados dados Firebase de produção nem a branch `main`.

## 3. Resultados consolidados

| Suite | Testes | Aprovados | Falhas |
|---|---:|---:|---:|
| Verificações estáticas | 14 | 14 | 0 |
| Firestore Security Rules Emulator | 10 | 10 | 0 |
| Integração funcional em Chrome | 10 | 10 | 0 |
| **Total** | **34** | **34** | **0** |

O comando consolidado `npm run test:all` executa as três suites em sequência e terminou com código de saída 0.

## 4. Testes de regras Firestore

| # | Cenário | Resultado |
|---:|---|---|
| 1 | Utilizador não autenticado não lê dados privados | PASS |
| 2 | Auto-registo apenas como membro pendente; sem auto-aprovação ou elevação de papel | PASS |
| 3 | Perfil pendente/inactivo não lê projectos nem tarefas | PASS |
| 4 | Membro activo lê apenas tarefas atribuídas | PASS |
| 5 | Membro actualiza apenas campos de progresso permitidos | PASS |
| 6 | Manager administra projectos/tarefas, mas não aprova utilizadores nem altera papéis | PASS |
| 7 | Apenas admin aprova/promove utilizadores; não elimina o próprio perfil | PASS |
| 8 | Utilizador altera apenas o próprio nome, não o papel nem o estado activo | PASS |
| 9 | Relatórios pertencem ao utilizador autenticado e a tarefa atribuída | PASS |
| 10 | Audit logs são criados pelo próprio, lidos por manager/admin e imutáveis | PASS |

As mensagens `PERMISSION_DENIED` no log correspondem às tentativas negativas deliberadas dos testes (operações que as regras devem bloquear). Não representam falhas de teste.

## 5. Testes funcionais ponta a ponta

O teste Playwright executou a aplicação num Google Chrome real, servida por um servidor HTTP temporário, e utilizou Auth Emulator e Firestore Emulator.

| # | Cenário | Resultado |
|---:|---|---|
| 1 | Registo através da interface cria perfil `member` com `active:false` | PASS |
| 2 | Login de utilizador pendente é rejeitado antes do acesso ao CRM | PASS |
| 3 | Login administrativo e carregamento do painel | PASS |
| 4 | Criação de projecto e confirmação da persistência | PASS |
| 5 | Aprovação administrativa de colaborador | PASS |
| 6 | Criação e atribuição de tarefa | PASS |
| 7 | Colaborador aceita tarefa, inicia execução e submete relatório | PASS |
| 8 | Administrador valida relatório e KPI reflecte tarefa concluída | PASS |
| 9 | Manager consulta equipa/KPIs sem controlos exclusivos de administrador | PASS |
| 10 | Nenhum erro JavaScript não tratado no navegador | PASS |

O teste funcional também confirmou a persistência dos registos relevantes directamente no Firestore Emulator.

Foi observado um pedido 404 não bloqueante do navegador para um recurso de ícone/fav icon não fornecido. Não foram observados erros JavaScript não tratados nem falhas nos fluxos funcionais.

## 6. Ajustes efectuados na aplicação durante a Fase 2

- Ligação explícita aos emuladores, protegida por parâmetro local e Project ID de demonstração.
- Configuração fictícia local `firebase-config.js`, ignorada pelo Git.
- Submissão do relatório e actualização do estado da tarefa agrupadas numa única operação Firestore `writeBatch`, evitando que um relatório seja criado sem a correspondente transição da tarefa.
- Registo de auditoria acrescentado às alterações de papel, actualizações de projectos/tarefas e eliminação de projectos.
- Testes estáticos adicionais para confirmar o isolamento do emulador, os registos de auditoria e a atomicidade da submissão do relatório.

## 7. Dependências e riscos remanescentes

- `npm audit --omit=dev`: **0 vulnerabilidades** nas dependências de produção.
- `npm audit` completo: **22 vulnerabilidades** nas dependências de desenvolvimento (15 moderadas, 6 altas e 1 crítica). Não foi executado `npm audit fix --force` nem uma actualização automática potencialmente disruptiva.
- Node.js 25.6.0 emitiu avisos de engine porque uma dependência transitiva (`superstatic`) declara suporte para Node 18, 20 e 22. Recomenda-se padronizar a ferramenta de desenvolvimento em Node.js 22 LTS e revalidar a suite.
- A função de auditoria da aplicação trata falhas de escrita como best-effort (`console.warn`); por isso, um registo de auditoria pode não ser gravado mesmo que a operação principal tenha sido concluída. Antes de produção, avaliar se operações administrativas críticas devem ser atómicas com o respectivo registo de auditoria e gerar alerta operacional quando a escrita falhar.
- A suite de regras usa `authenticatedContext` para simular identidades nas verificações de autorização; a suite funcional complementar testa o registo e login reais contra o Auth Emulator.
- Os testes no emulador não substituem uma validação final controlada do projecto Firebase real, que permanece fora do âmbito desta fase.

## 8. Comandos de reprodução

Pré-requisitos: Node.js, npm, JDK 21 e Google Chrome instalado.

```bash
npm install
npm run test:static
npm run test:rules
npm run test:functional
npm run test:all
```

`npm run test:functional` inicia os emuladores e cria um servidor HTTP temporário automaticamente. Não necessita do ficheiro Firebase de produção nem de credenciais reais.

## 9. Estado da publicação

**Sem deploy. Sem merge para `main`. Sem alterações no Firebase real.**

Os testes, dependências e configuração local pertencem ao clone de trabalho da branch `audit-remediation`. A versão candidata ainda requer revisão das vulnerabilidades de desenvolvimento, normalização do Node.js LTS e validação final antes de qualquer proposta de merge ou publicação.
