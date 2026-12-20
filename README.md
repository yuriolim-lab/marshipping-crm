# MARSHIPPING CRM — Executive Management System

Aplicação web estática para gestão de projectos, tarefas, relatórios e KPIs, com autenticação Firebase e dados partilhados via Cloud Firestore. Publicação prevista em GitHub Pages.

## Stack
- HTML/CSS/JavaScript (ES modules)
- Firebase Authentication (email/password)
- Cloud Firestore
- GitHub Pages

## 1. Criar o projecto Firebase (plano Spark)
1. Aceda a https://console.firebase.google.com/ e crie um projecto.
2. Em **Authentication → Sign-in method**, active **Email/Password**.
3. Em **Firestore Database**, crie uma base de dados em modo produção.
4. Em **Project settings → Your apps**, registe uma aplicação Web e copie a configuração.
5. Copie `firebase-config.example.js` para `firebase-config.js` e preencha os valores da aplicação.
6. Em **Firestore → Rules**, publique o conteúdo de `firestore.rules`.
7. Em **Authentication → Settings → Authorized domains**, confirme que o domínio `SEU-UTILIZADOR.github.io` está autorizado.

> A configuração Web Firebase contém identificadores públicos, não uma palavra-passe de servidor. A segurança dos dados depende das Firestore Security Rules e das restrições de acesso. Nunca coloque chaves privadas ou credenciais de serviço no frontend.

## 2. Criar o primeiro administrador
1. Registe a conta inicial através da aplicação.
2. No Firebase Console, abra **Firestore Database → users**.
3. Abra o documento cujo ID corresponde ao UID da conta (Authentication → Users).
4. Defina `role: admin` e `active: true`.
5. Termine sessão e volte a entrar. O painel administrativo ficará disponível.

As contas criadas pela página de registo começam sempre como `role: member` e `active: false`. O acesso aos dados da organização só é concedido depois da aprovação por um administrador. O administrador pode promover utilizadores a `manager` ou `admin` no módulo Equipa & KPIs.

## 3. Publicar no GitHub Pages (procedimento — requer autorização)

**Não executar durante a preparação RC1.** O merge para `main` e a publicação do frontend só podem ocorrer após revisão e autorização expressa.

1. Crie/seleccione o repositório GitHub `marshipping-crm`.
2. Carregue os ficheiros `index.html`, `styles.css`, `app.js`, `firebase-config.js` e `firestore.rules` (o `README.md` também pode ser incluído).
3. Em **Settings → Pages**, seleccione **Deploy from a branch**, branch `main`, pasta `/ (root)` e guarde.
4. Aguarde o deploy. O endereço será `https://SEU-UTILIZADOR.github.io/marshipping-crm/`.
5. Adicione esse domínio aos domínios autorizados do Firebase Authentication.

## 4. Perfis e permissões
- `admin`: acesso integral, gestão de utilizadores, projectos, tarefas e validação.
- `manager`: gestão de projectos e tarefas, validação de relatórios e gestão operacional.
- `member`: consulta de tarefas atribuídas, aceitação, execução e submissão de relatórios.

## 5. Fluxo de tarefas
Pendente → Aceite → Em execução → Relatório submetido → Validada / Concluída.
Um relatório devolvido regressa ao colaborador para correcção. O prazo é monitorizado e tarefas vencidas ficam sinalizadas.

## 6. KPI inicial
- Pontualidade: 40%
- Conclusão de tarefas: 25%
- Qualidade validada: 20%
- Comunicação e relatórios: 10%
- Responsabilidade: 5%

Os pesos são configuráveis no código nesta versão inicial. A pontuação é indicativa e requer volume suficiente de tarefas validadas para ser interpretada com rigor.

## 7. Limitações desta primeira versão
- Não envia emails nem notificações push; alertas são apresentados dentro da aplicação.
- Upload de anexos não está incluído nesta versão.
- A interface inclui recuperação de palavra-passe via Firebase Authentication (`sendPasswordResetEmail`). O fluxo foi validado no Auth Emulator; remetente, domínio e entrega real de email ainda exigem validação em staging.
- O registo de contas pode ser solicitado pela interface, mas novas contas ficam inactivas e sem acesso aos dados até aprovação administrativa.
- Firestore Spark tem limites de utilização gratuitos. Consulte a página de preços/quotas Firebase antes de produção e active alertas de orçamento; não há garantia de uso ilimitado.
- A pontuação KPI actual usa pesos fixos e qualidade inicial simplificada. Rever com a direcção antes de a usar para avaliação laboral, remuneração ou decisões disciplinares.

## 8. Execução local da aplicação com emuladores
A aplicação usa módulos JavaScript e Firebase. Para a servir, utilize um servidor HTTP local; não abra `index.html` directamente por `file://`.

A ligação aos emuladores só é activada quando se verificam simultaneamente três condições: parâmetro `?emulator=1`, hostname local (`localhost` ou `127.0.0.1`) e Project ID `demo-marshipping-crm`. O ficheiro `firebase-config.js` usado nos testes é local, contém apenas valores fictícios e está excluído do Git através do `.gitignore`. O teste funcional cria-o automaticamente a partir de `firebase-config.emulator.example.js` quando ainda não existe. Para abrir a aplicação manualmente, copie esse exemplo para `firebase-config.js`. Não o publique nem substitua a configuração Firebase real por estes valores.

Para abrir manualmente a aplicação no modo de teste:
1. Inicie os emuladores com `npx firebase emulators:start --only firestore,auth --project demo-marshipping-crm`.
2. Noutro terminal, execute `python -m http.server 8000`.
3. Abra `http://localhost:8000/?emulator=1`.

## 9. Testes automatizados de segurança e integração
Os testes usam exclusivamente Firebase Emulator Suite com o projecto de demonstração `demo-marshipping-crm`. Não requerem credenciais do projecto real, nem acesso ao Firebase de produção.

Pré-requisitos: Node.js (recomendado Node 22 LTS), npm, JDK 21 compatível com Firebase CLI 15.40.0 e Google Chrome instalado. Instale as dependências com `npm ci`.

- `npm run test:static` — verificações estáticas do código e das regras.
- `npm run test:rules` — testes de autorização Firestore com Auth e Firestore Emulators.
- `npm run test:functional` — teste de ponta a ponta com Chrome/Playwright; inicia os emuladores e um servidor HTTP temporário.
- `npm test` — testes estáticos e testes das regras.
- `npm run test:all` — executa a suite completa, incluindo a validação funcional.

Portas locais: Firestore `8180`, Auth `9199`. Se uma porta estiver ocupada, altere apenas a configuração local em `firebase.json`.

**Importante:** não execute `firebase deploy` durante a preparação RC1. Os testes não publicam regras, não fazem merge e não alteram dados de produção. Consulte `SECURITY-TEST-RESULTS.md` para os resultados da execução consolidada.

## 10. Release Candidate 1
A RC1 está em revisão na branch `audit-remediation`. A suite consolidada mais recente passou com 39/39 testes; a auditoria de produção apresenta zero vulnerabilidades e permanecem 13 vulnerabilidades moderadas em dependências transitivas de desenvolvimento. A RC1 ainda requer aceitação dos riscos, validação de staging e melhoria futura da auditoria server-side.

- Procedimento de revisão, publicação e reversão: `RELEASE-CANDIDATE-1.md`.
- Evidência de segurança e resultados: `SECURITY-TEST-RESULTS.md`.
- **Sem merge, sem deploy e sem publicação nesta fase.**
