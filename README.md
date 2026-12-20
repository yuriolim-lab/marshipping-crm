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

## 3. Publicar no GitHub Pages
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
- Não existe recuperação de palavra-passe personalizada na interface; use o fluxo de recuperação do Firebase Authentication Console ou adicione o ecrã de recuperação numa iteração seguinte.
- O registo de contas pode ser solicitado pela interface, mas novas contas ficam inactivas e sem acesso aos dados até aprovação administrativa.
- Firestore Spark tem limites de utilização gratuitos. Consulte a página de preços/quotas Firebase antes de produção e active alertas de orçamento; não há garantia de uso ilimitado.
- A pontuação KPI actual usa pesos fixos e qualidade inicial simplificada. Rever com a direcção antes de a usar para avaliação laboral, remuneração ou decisões disciplinares.

## 8. Teste local da aplicação
Como a aplicação usa módulos JavaScript e Firebase, sirva a pasta com um servidor HTTP local (não abra `index.html` directamente por `file://`). Exemplo: `python -m http.server 8000` e abra `http://localhost:8000`.

## 9. Testes locais de segurança Firestore
Os testes automatizados de regras usam exclusivamente Firebase Emulator Suite e o projecto de demonstração `demo-marshipping-crm`. Não é necessário `firebase-config.js`, credencial de serviço ou acesso ao projecto Firebase real.

Pré-requisitos: Node.js compatível, npm e JDK 21. Instale as dependências de desenvolvimento com `npm install` e execute:

```bash
npm test
```

O comando executa primeiro os testes estáticos e depois os testes de autorização no Firestore Emulator. O Auth Emulator também é iniciado para manter o ambiente de autenticação local. Portas locais configuradas: Firestore `8180`, Auth `9199`. Se uma porta estiver ocupada, altere apenas a configuração local em `firebase.json`.

**Importante:** não execute `firebase deploy` durante a auditoria. Os testes não publicam regras nem alteram dados de produção. Consulte `SECURITY-TEST-RESULTS.md` para o resultado registado desta execução.
