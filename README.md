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

## 2. Criar o primeiro administrador e aprovar utilizadores
1. Publique a aplicação num ambiente de teste e registe a primeira conta com o seu email corporativo.
2. O registo cria um perfil com `role: member` e `active: false`; a sessão termina automaticamente até existir aprovação.
3. No Firebase Console, abra **Authentication → Users** e copie o UID da primeira conta.
4. Abra **Firestore Database → users** e crie ou edite o documento cujo ID corresponde exactamente a esse UID.
5. Para o primeiro administrador, defina `uid` com esse UID, `role: admin` e `active: true`. Guarde.
6. Volte à aplicação e inicie sessão. O painel administrativo ficará disponível.
7. Os registos seguintes aparecem como pendentes em **Equipa & KPIs**. Um administrador aprova-os e atribui o perfil adequado.

As regras Firestore impedem que o próprio utilizador active a sua conta ou altere o seu perfil. Apenas um administrador activo pode aprovar, desactivar ou alterar funções.

## 3. Publicar no GitHub Pages
1. Crie um repositório GitHub, por exemplo `marshipping-crm`.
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
- O formulário de registo continua público, mas novas contas ficam pendentes (`active: false`) e não conseguem aceder aos dados até aprovação administrativa. Para uma organização fechada, desactive também o registo público e implemente convites através de um ambiente administrativo seguro.
- Firestore Spark tem limites de utilização gratuitos. Consulte a página de preços/quotas Firebase antes de produção e active alertas de orçamento; não há garantia de uso ilimitado.
- A pontuação KPI actual usa pesos fixos e qualidade inicial simplificada. Rever com a direcção antes de a usar para avaliação laboral, remuneração ou decisões disciplinares.

## 8. Teste local
Como a aplicação usa módulos JavaScript e Firebase, sirva a pasta com um servidor HTTP local (não abra `index.html` directamente por `file://`). Exemplo: `python -m http.server 8000` e abra `http://localhost:8000`.
