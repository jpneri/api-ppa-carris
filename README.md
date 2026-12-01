# PPA Carris — API e painel administrativo

## Visão geral

Serviço backend responsável pela API REST do aplicativo de passageiros e por um painel administrativo web para operação dos dados. A autenticação dos passageiros é feita por link de acesso enviado por e-mail, que gera um token JWT após validação. O painel administrativo usa um fluxo de autenticação próprio com JWT administrativo.

## Principais funcionalidades

- Autenticação sem senha (link mágico por e-mail) e emissão de token JWT.
- Validação de token, renovação de sessão e logout.
- Rate limiting no pedido de link de acesso.
- Painel administrativo com gestão de utilizadores, estabelecimentos, posts, benefícios, cartões de fidelidade, tickets e XP.
- Endpoints para o aplicativo: onboarding, estabelecimentos, reservas, votação, favoritos, jogos, perfil e notificações.
- Upload e gestão de imagens e documentos.
- CORS configurável por ambiente.
- Scripts de linha de comando para importação de dados e manutenção de tokens.

## Stack tecnológico

| Camada | Tecnologia |
|---|---|
| Linguagem | PHP 8.2 ou superior |
| Framework HTTP | Slim 4 |
| Templates | Twig (painel administrativo) |
| Base de dados | MySQL ou MariaDB com PDO |
| Configuração | vlucas/phpdotenv e variáveis de ambiente |
| E-mail | Função nativa de e-mail do PHP, configurada no servidor |
| Autenticação | JWT para utilizadores e JWT administrativo para o painel |

## Arquitetura

O ponto de entrada HTTP é `index.php`, que carrega o bootstrap Slim. A configuração é centralizada em `src/Config/App.php` e lida exclusivamente de variáveis de ambiente. As rotas estão separadas por área: rotas públicas e do aplicativo, rotas da API administrativa e rotas do painel. Controllers, middleware e serviços ficam em `src/`, organizados por domínio.

## Estrutura de diretórios

```text
assets/         CSS, JavaScript e ícones do painel
database/       Migrações e schema (não publicados)
src/            Configuração, controllers, middleware, domínios e serviços
views/          Templates Twig do painel administrativo
scripts/        Utilitários de linha de comando
storage/        Runtime de logs e uploads
bootstrap.php   Inicialização da aplicação
index.php       Ponto de entrada HTTP
routes.php      Rotas públicas e do aplicativo
routes_admin_api.php  Rotas da API administrativa
routes_admin_ui.php   Rotas do painel administrativo
composer.json   Dependências PHP
```

## Requisitos

- PHP 8.2 ou superior com PDO/MySQL, mbstring, openssl, json e fileinfo.
- Composer.
- MySQL 5.7+ ou MariaDB compatível.
- Apache com reescrita de URL habilitada.

## Configuração

A configuração é lida de variáveis de ambiente carregadas de um arquivo `.env` na raiz, que não é versionado. Chaves reconhecidas:

### Aplicação

- `APP_NAME`, `APP_ENV`, `APP_DEBUG`, `APP_TIMEZONE`, `APP_URL`, `APP_BASE_PATH`.

### Banco de dados

- `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`.

### JWT e painel

- `JWT_SECRET`, `JWT_ALGORITHM`, `JWT_EXPIRATION`.
- `ADMIN_JWT_SECRET`, `ADMIN_JWT_ALGORITHM`, `ADMIN_JWT_EXPIRATION`.

### Link de acesso

- `AUTH_LINK_EXPIRATION_MINUTES`, `AUTH_RATE_LIMIT_WINDOW_MINUTES`, `AUTH_RATE_LIMIT_MAX_REQUESTS`, `AUTH_VERIFY_BASE_URL`, `AUTH_AFTER_VERIFY_REDIRECT_URL`.

### E-mail e CORS

- `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`.
- `CORS_ALLOWED_ORIGINS`, `CORS_ALLOWED_METHODS`, `CORS_ALLOWED_HEADERS`.

Em produção, o sistema interrompe a inicialização se as chaves obrigatórias estiverem ausentes.

## Instalação

1. Instalar as dependências com o Composer.
2. Criar o arquivo `.env` no servidor com as variáveis acima.
3. Configurar o servidor web com o document root na raiz do projeto.
4. Garantir permissões de escrita em `storage/`.

## Execução e manutenção

- O servidor web deve encaminhar as requisições para `index.php`.
- Os scripts em `scripts/` são utilitários de linha de comando e recusam execução via navegador.
- O painel administrativo é servido pelo mesmo projeto, em rotas próprias.

## Base de dados

Os scripts SQL, migrações e schema **não são publicados** neste repositório. O banco deve ser criado e mantido no ambiente de destino.

## Segurança

- Nenhuma credencial ou endereço de infraestrutura é versionado.
- Chaves JWT e de banco vêm exclusivamente do ambiente.
- Erros internos não são devolvidos ao cliente fora do modo de depuração.
- Scripts operacionais exigem execução por linha de comando.
- CORS deve ser restringido ao domínio do aplicativo em produção.

## Licença

Código proprietário. Todos os direitos reservados ao titular do projeto.
