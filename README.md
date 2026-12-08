<p align="center">
  <a href="https://mucrm.com.br">
    <img src="https://mucrm.com.br/logo.png" alt="MUCRM" width="220">
  </a>
</p>

# MUCRM Installer

Comando global para criar projetos [MUCRM](https://mucrm.com.br):

```bash
mucrm new meu-projeto
```

O instalador não baixa ZIP nem copia arquivos por conta própria: ele confere o ambiente e
executa `composer create-project devkavod/mucrm-skeleton meu-projeto`. O projeto criado
recebe o framework ([`devkavod/mucrm-framework`](https://packagist.org/packages/devkavod/mucrm-framework))
em `vendor/` e uma `app_key` gerada na hora.

## Requisitos

- PHP 8.1 ou superior
- Composer 2 no `PATH` (o comando `composer`)

## Instalação

```bash
composer global require devkavod/mucrm-installer
```

A pasta de binários globais do Composer precisa estar no `PATH`. Para descobrir qual é:

```bash
composer global config bin-dir --absolute
```

- Linux/macOS: geralmente `~/.config/composer/vendor/bin` ou `~/.composer/vendor/bin`.
  Adicione ao `~/.bashrc` ou `~/.zshrc`: `export PATH="$PATH:$HOME/.config/composer/vendor/bin"`.
- Windows: geralmente `%APPDATA%\Composer\vendor\bin`. O instalador oficial do Composer
  para Windows já inclui essa pasta no `PATH`.

## Uso

```bash
mucrm new meu-projeto
cd meu-projeto
# configure o banco de dados em config/system.php
php mucrm migrate
php mucrm serve    # http://127.0.0.1:8000 (ou pelo Apache/XAMPP: o .htaccess já vem pronto)
```

O instalador pergunta a stack das views: **PHP** (padrão, views `.mucrm.php` sem build),
**Vue** ou **React** (Inertia). Para não perguntar, passe `--php`, `--vue` ou `--react`
(ou `--stack=`). Com Vue ou React, ele roda `php mucrm publish:inertia vue|react` no
projeto criado; depois, rode `npm install` e `npm run dev` na pasta do projeto (requer
Node.js 20.19+ ou 22.12+):

```bash
mucrm new meu-projeto --vue
```

Fora de um terminal (CI, scripts), sem opção, a stack é `php`. Dá para trocar depois, sem
recriar o projeto: `php mucrm publish:inertia vue` dentro dele.

| Comando            | Descrição                                                    |
|--------------------|--------------------------------------------------------------|
| `mucrm new <nome>` | Cria o projeto na pasta `<nome>`                             |
| `mucrm about`      | Versão do installer, PHP, Composer, sistema, terminal e links |
| `mucrm --version`  | Mostra a versão do instalador                                |
| `mucrm --help`     | Mostra a ajuda                                               |

| Opção             | Descrição                                                     |
|-------------------|---------------------------------------------------------------|
| `--php`           | `new`: stack php, views `.mucrm.php` sem build (padrão)       |
| `--vue`           | `new`: stack vue (`php mucrm publish:inertia vue`)            |
| `--react`         | `new`: stack react (`php mucrm publish:inertia react`)        |
| `--stack=`        | `new`: o mesmo, por nome (`--stack=php\|vue\|react`)          |
| `-v`, `--verbose` | `new`: mostra a saída completa do Composer, em vez das etapas |
| `--no-ansi`       | Sem cores nem animações (logs, CI)                            |
| `--ansi`          | Força cores mesmo com a saída redirecionada                   |

Os comandos do framework (`migrate`, `make:model`, `cron:run`...) são do CLI de cada
projeto: rode `php mucrm` dentro da pasta do projeto.

### O que aparece no terminal

```text
  ███╗   ███╗██╗   ██╗ ██████╗██████╗ ███╗   ███╗
  ████╗ ████║██║   ██║██╔════╝██╔══██╗████╗ ████║
  ██╔████╔██║██║   ██║██║     ██████╔╝██╔████╔██║
  ██║╚██╔╝██║██║   ██║██║     ██╔══██╗██║╚██╔╝██║
  ██║ ╚═╝ ██║╚██████╔╝╚██████╗██║  ██║██║ ╚═╝ ██║
  ╚═╝     ╚═╝ ╚═════╝  ╚═════╝╚═╝  ╚═╝╚═╝     ╚═╝
  G A M E   F R A M E W O R K

  MUCRM Framework Installer                v1.1.0
  ───────────────────────────────────────────────

  Criando a aplicação meu-projeto...

  ✓ PHP 8.2.12
  ✓ Composer 2.10.3                                           0.2s
  ✓ Pasta ./meu-projeto disponível
  ✓ MUCRM Skeleton v1.0.0 baixado                             3.4s
  ✓ Dependências resolvidas (5 pacotes)                       0.4s
  ⠦ Instalando dependências  3/5  symfony/var-dumper          0.4s
```

As etapas e contadores vêm do que o próprio Composer anuncia durante o `create-project`
(nada é simulado). A saída dele vai para um log; se algo falhar, aparecem a etapa que
falhou, a causa provável, as últimas linhas do Composer e o caminho do log completo.

### Terminais

- **Windows Terminal, VS Code, terminais de Linux/macOS com UTF-8:** cores, símbolos
  Unicode e animação.
- **PowerShell/CMD no console clássico do Windows:** cores (Windows 10+) e símbolos ASCII.
- **Console sem suporte a ANSI:** sem cores; a animação usa só `\r`.
- **Saída redirecionada, CI (`CI=true`) ou `--no-ansi`:** sem animação; só as linhas de
  resultado de cada etapa.
- **`NO_COLOR`:** desliga as cores (https://no-color.org).

### O que o `mucrm new` confere

- **Nome:** letras, números, `-`, `_` e `.`, começando por letra ou número, sem espaços
  ou barras, e sem nomes reservados do Windows (`con`, `nul`, `com1`...).
- **Pasta:** se `<nome>` já existe, nada é feito.
- **PHP e Composer:** PHP 8.1+ (também o PHP usado pelo Composer) e Composer 2.
- **Resultado:** depois do `create-project`, confere `vendor/` e o framework e executa
  `php mucrm` no projeto. Só então informa sucesso.

Se o Composer falhar (rede, pacote não encontrado, dependências, requisitos do PHP) ou a
instalação for interrompida com Ctrl+C, a mensagem indica a causa provável e a pasta criada
por essa execução é removida. Pastas que já existiam nunca são tocadas. O log da instalação
fica na pasta temporária do sistema (`mucrm-new-<nome>-*.log`) quando há falha e é apagado
quando dá certo.

Códigos de saída: `0` sucesso, `1` falha, `2` uso inválido, `130` interrompido.

### Qual Composer é usado

1. `COMPOSER_BINARY`, quando o instalador roda a partir do próprio Composer;
2. `composer.phar` na pasta atual;
3. `composer` no `PATH`.

## Sem o instalador

O instalador é só um atalho. O mesmo resultado sai de:

```bash
composer create-project devkavod/mucrm-skeleton meu-projeto
```

## Atualizando

```bash
composer global update devkavod/mucrm-installer
```

## Documentação

[mucrm.com.br/docs](https://mucrm.com.br/docs)

## Licença

MIT. Veja [LICENSE](LICENSE).
