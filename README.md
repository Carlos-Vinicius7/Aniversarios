# Agenda de Aniversários

Sistema web para cadastrar pessoas e datas de aniversário, organizar celebrações e acompanhar alertas, ações e notas em um calendário.

## Situação da publicação

- **Aplicação publicada:** [http://savir008.tecnologia.ws/](http://savir008.tecnologia.ws/).
- **Acesso ao sistema:** [Abrir tela de login](http://savir008.tecnologia.ws/Frontend/src/Pages/Auth/login.html#entrar).
- **Código-fonte:** [Carlos-Vinicius7/Aniversarios](https://github.com/Carlos-Vinicius7/Aniversarios).

> A página inicial e a tela de login foram acessadas em 30/11/2026. A API respondeu com sessão não autenticada quando consultada sem credenciais; os fluxos internos, a persistência e o funcionamento após o login não foram validados nesta verificação. O endereço fornecido usa HTTP; recomenda-se habilitar HTTPS na hospedagem.

### Acesso de demonstração

Conta pública exclusiva para testes, sem dados reais:

- **E-mail:** `ads@gmail.com`
- **Senha:** `12345678`

Use esta conta somente na demonstração publicada. Não reutilize a senha em outros serviços nem cadastre informações pessoais ou sensíveis.

## Funcionalidades

- **Dashboard:** indicadores de aniversários, aniversários próximos por período e equipe, atividades recentes e alertas.
- **Cadastro de pessoas:** registro e edição de colaboradores, clientes, contatos externos, familiares, amigos e outros grupos; dados de contato, equipe, cargo, preferências e consentimento.
- **Busca e filtros:** localização de pessoas por nome/e-mail, equipe, tipo e mês.
- **Calendário:** aniversários recorrentes por mês, notas vinculadas a datas e detalhes selecionáveis por dia.
- **Preferências de celebração:** canal, antecedência, observações e consentimento, incluindo edição das preferências próprias.
- **Alertas e mensagens:** configuração de antecedência, horário, responsáveis e canais; geração de links para WhatsApp e e-mail e registro de mensagens no histórico.
- **Ações comemorativas:** planejamento de presentes, cartões, eventos e outras ações; responsável, data, orçamento e acompanhamento de status.
- **Histórico:** consulta e filtro de alertas, notificações, mensagens e ações.
- **Exportação de calendário:** download de aniversários em formato iCalendar (`.ics`), compatível com calendários que suportam esse formato.
- **Notas pessoais:** criação, edição, exclusão e visualização de notas no calendário.
- **Perfil e contas:** edição do próprio perfil e preferências; administradores podem criar e administrar contas e responsabilidades.
- **Controle de acesso por papel:** permissões e visibilidade variam conforme o ator autenticado.

### Atores e permissões

O sistema define seis atores:

| Ator | Escopo principal |
|---|---|
| Administrador | Gerencia contas e responsabilidades; possui acesso administrativo amplo. |
| RH | Mantém cadastros, alertas, mensagens e ações da organização. |
| Gestor | Acompanha a equipe atribuída e pode gerenciar ações e alertas conforme as permissões. |
| Colaborador | Consulta informações permitidas e altera suas próprias preferências de celebração. |
| Cliente | Acessa somente as áreas e informações permitidas para sua conta. |
| Serviço de Notificações / Calendário | Ator interno para operações de notificação e calendário; não pode ser atribuído a uma conta. |

As permissões são verificadas no backend. Ocultar uma opção na interface não substitui a autorização da API.

## Requisitos

### Requisitos funcionais

| ID | Requisito |
|---|---|
| RF-01 | Registrar e editar pessoas e seus dados de aniversário, contato, equipe e classificação. |
| RF-02 | Consultar pessoas e aniversários respeitando as permissões do usuário e, para gestores, a equipe atribuída. |
| RF-03 | Pesquisar e filtrar cadastros por texto, equipe, tipo e mês. |
| RF-04 | Configurar consentimento, canal preferido, observações e antecedência de celebração. |
| RF-05 | Exibir aniversários próximos e estatísticas no dashboard e oferecer visualização e resumo mensal no calendário. |
| RF-06 | Configurar alertas, horário, canais e responsáveis pela notificação. |
| RF-07 | Preparar links para mensagem por WhatsApp e e-mail e registrar mensagens no histórico. A abertura do link depende da ação do usuário e do aplicativo correspondente. |
| RF-08 | Planejar ações comemorativas com tipo, descrição, responsável, data, orçamento e status. |
| RF-09 | Consultar e filtrar o histórico de notificações e ações. |
| RF-10 | Exportar aniversários em arquivo `.ics`. |
| RF-11 | Criar, editar e excluir notas pessoais vinculadas a datas. |
| RF-12 | Autenticar usuários, gerenciar sessão, perfil, preferências e contas conforme o papel. |

### Requisitos não funcionais

- **RNF-01 — Segurança:** API em PHP, sessão de usuário, autorização por papel e armazenamento de senhas com `password_hash`/`password_verify`.
- **RNF-02 — Persistência:** MySQL/MariaDB com PDO para os dados persistentes; o sistema também possui repositórios em memória para demonstração e testes.
- **RNF-03 — Usabilidade:** interface em português (pt-BR), navegação por telas, formulários com validação, filtros e retorno visível de sucesso/erro.
- **RNF-04 — Acessibilidade:** estrutura semântica, rótulos de campos, estados anunciados por tecnologia assistiva e suporte a teclado nos principais fluxos.
- **RNF-05 — Compatibilidade:** navegador moderno com suporte a JavaScript, `fetch`, DOM moderno e recursos HTML5; o backend requer PHP e extensões correspondentes.
- **RNF-06 — Manutenibilidade:** separação entre interface, módulo de dados, controladores, serviços, modelos e repositórios.
- **RNF-07 — Implantação:** para uso persistente, disponibilizar servidor web com PHP, extensão PDO MySQL e banco MySQL/MariaDB configurado. A interface também carrega bibliotecas e fontes de CDNs externas.

## Arquitetura

```mermaid
flowchart LR
    U[Usuário] --> UI[Frontend: HTML, CSS e JavaScript]
    UI --> DATA[DadosAplicacao: fetch e estado da interface]
    DATA --> API[Backend PHP: API JSON e sessão]
    API --> CTRL[Controladores]
    CTRL --> SVC[Serviços de aplicação]
    SVC --> REPO[Interfaces de repositório]
    REPO --> MYSQL[(MySQL/MariaDB via PDO)]
    REPO --> MEM[Repositórios em memória]
```

### Organização do código

```text
.
├── index.html                         # Página inicial pública
├── Frontend/
│   └── src/
│       ├── Pages/                     # Aplicação, autenticação e fragmentos
│       ├── JavaScript/                # Dados compartilhados e lógica das telas
│       ├── CSS/                       # Estilos globais e por tela
│       └── Img/                       # Recursos visuais
└── Backend/
    ├── src/
    │   ├── index.php                  # Entrada HTTP da API
    │   ├── Controller/                # Rotas, validações e coordenação
    │   ├── Service/                   # Regras de negócio
    │   ├── Models/                    # Entidades e papéis
    │   ├── Repository/                # Interfaces e persistência PDO/memória
    │   ├── Database/                  # Conexão PDO
    │   └── Config/                    # Exemplo e configuração local do banco
    └── tests/                         # Testes de casos de uso e conexão
```

O frontend é uma aplicação de página única: a navegação carrega fragmentos HTML sem recarregar a página. `Frontend/src/JavaScript/AppData.js` coordena o estado e as chamadas HTTP, com funcionalidades auxiliares separadas por domínio em módulos como datas, dashboard, notas, histórico e notificações. O backend recebe as rotas em `Backend/src/index.php`, valida sessão e permissões, encaminha operações para controladores e serviços e acessa dados por interfaces de repositório.

Quando o banco não está configurado ou não pode ser acessado, o backend pode iniciar repositórios em memória com dados demonstrativos. **Esses dados não são persistidos** e algumas operações, como gerenciamento de contas, ficam indisponíveis. Para operação real, configure e teste o MySQL antes de cadastrar dados.

## Jornada de usabilidade

1. **Acesso:** a pessoa abre a página inicial e seleciona **Entrar**.
2. **Autenticação:** informa e-mail e senha. Se a conta exigir troca da senha inicial, o sistema solicita a nova senha antes de abrir a aplicação.
3. **Dashboard:** consulta os indicadores e aniversários próximos; pode ajustar período/equipe e usar ações disponíveis para seu papel.
4. **Calendário:** navega entre meses, seleciona um dia e consulta aniversários e notas associados.
5. **Pessoas & Aniversários:** pesquisa e filtra os cadastros. Conforme a permissão, pode cadastrar/editar pessoas, alterar preferências próprias, preparar mensagens, configurar alertas ou planejar ações.
6. **Ações & Histórico:** acompanha ações planejadas, atualiza o andamento e consulta registros de notificações e celebrações, quando permitido.
7. **Notas:** cria uma nota, escolhe a data e pode editá-la ou removê-la; a nota aparece no calendário.
8. **Perfil:** atualiza dados pessoais e preferências de notificação. Administradores também podem abrir **Gerenciar contas**.
9. **Saída:** encerra a sessão usando **Sair**.

### Interações importantes

- Os filtros da tela de aniversários atualizam os resultados imediatamente; **Limpar** remove todos os filtros.
- A contagem e o estado vazio explicam quantos registros correspondem à busca.
- Mensagens de erro e sucesso aparecem junto à área de trabalho; ações destrutivas pedem confirmação.
- Links de WhatsApp e e-mail são preparados a partir dos dados cadastrados. Eles abrem o aplicativo/serviço correspondente; não representam envio automático garantido.
- A navegação e os controles respeitam o papel da conta, com restrições também aplicadas pela API.

## Como executar localmente

### Pré-requisitos

- PHP 8.0 ou superior.
- Extensão `pdo_mysql` habilitada no PHP.
- MySQL/MariaDB para persistência.
- Navegador moderno.
- Acesso à internet para carregar Bootstrap, ícones e fontes servidos por CDNs.

### Configuração

1. Clone o repositório:

   ```bash
   git clone https://github.com/Carlos-Vinicius7/Aniversarios.git
   cd Aniversarios
   ```

2. Crie um banco de dados MySQL/MariaDB e configure as variáveis de ambiente:

   ```text
   DB_HOST=localhost
   DB_PORT=3306
   DB_NAME=aniversarios
   DB_USER=seu_usuario
   DB_PASSWORD=sua_senha
   ```

   As variáveis de ambiente têm precedência sobre os valores de `database.local.php`. Alternativamente, copie `Backend/src/Config/database.example.php` para `Backend/src/Config/database.local.php` e preencha os valores. O arquivo `database.local.php` é local e não deve ser versionado.

   **Atenção:** o projeto não inclui um script de migração que prepare todo o esquema do banco. A inicialização da API cria algumas tabelas de negócio, mas espera que tabelas como `tbUsuarios`, `tbPreferencias`, `tbNotas` e `tbAtividades` já existam. Prepare o esquema antes de iniciar. Também é necessário provisionar a primeira conta de administrador; a tela de autenticação oferece entrada, mas não contém formulário de cadastro.

3. Inicie o servidor PHP de desenvolvimento na raiz do projeto:

   ```bash
   php -S 127.0.0.1:8000
   ```

4. Abra [http://127.0.0.1:8000/](http://127.0.0.1:8000/) para a página inicial. A aplicação autenticada está em [http://127.0.0.1:8000/Frontend/src/Pages/Auth/login.html](http://127.0.0.1:8000/Frontend/src/Pages/Auth/login.html).

O servidor embutido do PHP é somente para desenvolvimento. Para publicar, use uma hospedagem com PHP e banco de dados, configure HTTPS e variáveis de ambiente, proteja credenciais, valide permissões e teste os fluxos no ambiente publicado.

## Testes

Execute os testes dos atores e casos de uso:

```bash
php Backend/tests/AtoresCasosDeUsoTest.php
```

O script `Backend/tests/test_connection.php` verifica a conexão ao banco configurado e requer credenciais válidas.

## Link de publicação

[http://savir008.tecnologia.ws/](http://savir008.tecnologia.ws/) — página publicada. Para acessar o sistema, use a [tela de login](http://savir008.tecnologia.ws/Frontend/src/Pages/Auth/login.html#entrar).
