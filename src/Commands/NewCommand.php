<?php

namespace MUCRM\Installer\Commands;

use MUCRM\Installer\Installer;
use MUCRM\Installer\Support\Composer;
use MUCRM\Installer\Support\Filesystem;
use MUCRM\Installer\Support\Output;
use MUCRM\Installer\Support\Process;

/**
 * mucrm new <nome>: cria o projeto com "composer create-project devkavod/mucrm-skeleton <nome>".
 *
 * Nunca mexe em pasta que já existia: se a pasta de destino existe, nada é feito; se a
 * criação falha ou é interrompida, só a pasta criada por esta execução é removida.
 */
final class NewCommand
{
    private const NAME_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,99}$/';

    private const WINDOWS_RESERVED = '/^(con|prn|aux|nul|com[0-9]|lpt[0-9])(\..*)?$/i';

    private bool $interrupted = false;

    public function __construct(private Output $output)
    {
    }

    /** @param list<string> $args */
    public function handle(array $args): int
    {
        $name = null;

        foreach ($args as $arg) {
            if (in_array($arg, ['--help', '-h'], true)) {
                $this->usage();

                return Installer::SUCCESS;
            }

            if (str_starts_with($arg, '-')) {
                $this->output->error("Opção desconhecida: {$arg}");
                $this->output->hint('Uso: mucrm new <nome>');

                return Installer::INVALID;
            }

            if ($name !== null) {
                $this->output->error('Informe apenas um nome de projeto.');
                $this->output->hint('Uso: mucrm new <nome>');

                return Installer::INVALID;
            }

            $name = $arg;
        }

        if ($name === null || $name === '') {
            $this->output->error('Informe o nome do projeto.');
            $this->output->hint('Uso: mucrm new <nome>');

            return Installer::INVALID;
        }

        if ($problem = $this->validateName($name)) {
            $this->output->error("Nome de projeto inválido: \"{$name}\".");
            $this->output->hint($problem);

            return Installer::INVALID;
        }

        $cwd = getcwd();

        if ($cwd === false) {
            $this->output->error('Não foi possível identificar a pasta atual.');

            return Installer::FAILURE;
        }

        $target = $cwd . DIRECTORY_SEPARATOR . $name;

        if (file_exists($target) || is_link($target)) {
            $this->output->error("A pasta \"{$name}\" já existe em {$cwd}.");
            $this->output->hint('Nada foi alterado. Escolha outro nome ou remova a pasta antes.');

            return Installer::FAILURE;
        }

        if (!is_writable($cwd)) {
            $this->output->error("Sem permissão de escrita em {$cwd}.");

            return Installer::FAILURE;
        }

        $composer = $this->checkEnvironment($cwd);

        if ($composer === null) {
            return Installer::FAILURE;
        }

        return $this->create($composer, $name, $cwd, $target);
    }

    /** Devolve o motivo quando o nome não serve para pasta de projeto; null quando serve. */
    public function validateName(string $name): ?string
    {
        if (!preg_match(self::NAME_PATTERN, $name)) {
            return 'Use letras, números, "-", "_" ou ".", começando por letra ou número (até 100 caracteres), sem espaços nem barras.';
        }

        if (preg_match(self::WINDOWS_RESERVED, $name)) {
            return 'Esse nome é reservado pelo Windows.';
        }

        if (str_ends_with($name, '.')) {
            return 'O nome não pode terminar com ponto.';
        }

        return null;
    }

    private function checkEnvironment(string $cwd): ?Composer
    {
        $this->output->info('Verificando o ambiente...');

        if (version_compare(PHP_VERSION, Installer::MIN_PHP, '<')) {
            $this->output->error('O MUCRM requer PHP ' . Installer::MIN_PHP . ' ou superior. Versão atual: ' . PHP_VERSION);

            return null;
        }

        $composer = Composer::locate($cwd);

        if ($composer === null) {
            $this->output->error('Composer não encontrado.');
            $this->output->hint('Instale o Composer 2 (https://getcomposer.org/download/) e confira se o comando "composer" está no PATH.');

            return null;
        }

        if (version_compare($composer->version, Installer::MIN_COMPOSER, '<')) {
            $this->output->error("O MUCRM requer Composer 2. Versão encontrada: {$composer->version}");
            $this->output->hint('Atualize com: composer self-update --2');

            return null;
        }

        // O Composer pode rodar com outro PHP (outro executável no PATH); o projeto vai usar esse.
        if ($composer->phpVersion !== null && version_compare($composer->phpVersion, Installer::MIN_PHP, '<')) {
            $this->output->error("O Composer está usando PHP {$composer->phpVersion}; o MUCRM requer PHP " . Installer::MIN_PHP . ' ou superior.');
            $this->output->hint('Ajuste o PATH para que o Composer use um PHP compatível.');

            return null;
        }

        $this->output->info('PHP ' . ($composer->phpVersion ?? PHP_VERSION) . ', Composer ' . $composer->version);

        return $composer;
    }

    private function create(Composer $composer, string $name, string $cwd, string $target): int
    {
        $this->output->info("Criando o projeto {$this->output->bold($name)} com " . Installer::SKELETON . '...');
        $this->output->line();

        $command = [
            ...$composer->command,
            'create-project',
            Installer::SKELETON,
            $name,
            '--prefer-dist',
            '--remove-vcs',
            '--no-interaction',
            $this->output->colors() ? '--ansi' : '--no-ansi',
        ];

        $log = '';
        $this->trapInterruptions();

        $code = Process::stream($command, $cwd, function (string $chunk) use (&$log): void {
            $this->output->raw($chunk);
            $log = substr($log . $chunk, -20000);
        });

        $this->output->line();

        if ($this->interrupted) {
            $this->output->error('Instalação interrompida.');
            $this->cleanup($target, $cwd);

            return Installer::INTERRUPTED;
        }

        if ($code === null) {
            $this->output->error('Não foi possível executar o Composer.');
            $this->cleanup($target, $cwd);

            return Installer::FAILURE;
        }

        if ($code === -1) {
            $this->output->error('O Composer foi encerrado antes de terminar a instalação.');
            $this->cleanup($target, $cwd);

            return Installer::FAILURE;
        }

        if ($code !== 0) {
            $this->output->error("O Composer terminou com erro (código {$code}).");
            $this->output->hint($this->diagnose($log));
            $this->cleanup($target, $cwd);

            return Installer::FAILURE;
        }

        if ($missing = $this->missingFiles($target)) {
            $this->output->error('O Composer terminou, mas o projeto ficou incompleto. Faltando: ' . implode(', ', $missing));
            $this->cleanup($target, $cwd);

            return Installer::FAILURE;
        }

        // Garante que o engine carrega de verdade antes de anunciar sucesso.
        [$bootCode, $bootOutput] = Process::capture([PHP_BINARY, 'mucrm'], $target);

        if ($bootCode !== 0) {
            $this->output->error('O projeto foi criado, mas "php mucrm" falhou:');
            $this->output->hint(trim($bootOutput));
            $this->output->hint("A pasta {$name} foi mantida para análise.");

            return Installer::FAILURE;
        }

        $this->success($name, $target);

        return Installer::SUCCESS;
    }

    /** Explica a causa provável a partir da saída do Composer. */
    private function diagnose(string $log): string
    {
        $text = strtolower(preg_replace('/\e\[[0-9;]*m/', '', $log) ?? $log);

        // A ordem importa: "could not find package ... using your PHP version" é problema de PHP.
        return match (true) {
            str_contains($text, 'requires php') || str_contains($text, 'requires ext-')
                || str_contains($text, 'your php version')
                => 'O PHP ou as extensões deste computador não atendem aos requisitos do projeto (veja a mensagem do Composer acima).',
            str_contains($text, 'could not find package') || str_contains($text, 'could not find a matching version')
                => 'O pacote ' . Installer::SKELETON . ' não foi encontrado. Confira sua conexão e o repositório configurado no Composer.',
            str_contains($text, 'could not be downloaded') || str_contains($text, 'curl error')
                || str_contains($text, 'failed to download') || str_contains($text, 'could not resolve host')
                || str_contains($text, 'timed out') || str_contains($text, 'network')
                => 'Falha de rede ao baixar os pacotes. Confira a conexão (e o proxy, se houver) e tente de novo.',
            str_contains($text, 'requirements could not be resolved')
                => 'As dependências do projeto não puderam ser resolvidas (veja a mensagem do Composer acima).',
            str_contains($text, 'permission denied') || str_contains($text, 'failed to open stream')
                => 'Erro de permissão ao gravar arquivos. Confira as permissões da pasta atual.',
            default => 'Veja a mensagem do Composer acima.',
        };
    }

    /** @return list<string> */
    private function missingFiles(string $target): array
    {
        $required = [
            'composer.json',
            'mucrm',
            'index.php',
            'bootstrap/app.php',
            'config/system.php',
            'vendor/autoload.php',
            'vendor/devkavod/mucrm-framework/composer.json',
        ];

        return array_values(array_filter(
            $required,
            static fn (string $file): bool => !is_file($target . DIRECTORY_SEPARATOR . $file),
        ));
    }

    /** Remove a pasta do projeto, que não existia antes desta execução (checado em handle()). */
    private function cleanup(string $target, string $cwd): void
    {
        clearstatcache();

        if (!file_exists($target)) {
            $this->output->hint('Nenhum arquivo foi criado.');

            return;
        }

        $failures = Filesystem::removeDirectory($target, $cwd);

        if ($failures === []) {
            $this->output->hint('A pasta criada por esta instalação foi removida.');

            return;
        }

        $this->output->warning("Não foi possível remover tudo de {$target}. Remova a pasta manualmente.");
    }

    /**
     * Ctrl+C chega também ao Composer, que é encerrado; aqui o sinal só é anotado, para o
     * instalador esperar o Composer terminar e limpar a pasta antes de sair.
     */
    private function trapInterruptions(): void
    {
        $flag = function (): void {
            $this->interrupted = true;
        };

        if (function_exists('pcntl_async_signals') && function_exists('pcntl_signal')) {
            pcntl_async_signals(true);
            pcntl_signal(SIGINT, $flag);
            pcntl_signal(SIGTERM, $flag);
        } elseif (function_exists('sapi_windows_set_ctrl_handler')) {
            @sapi_windows_set_ctrl_handler(static function () use ($flag): void {
                $flag();
            });
        }
    }

    private function success(string $name, string $target): void
    {
        $o = $this->output;
        $system = @file_get_contents($target . '/config/system.php');

        $o->success("Projeto {$name} criado em {$target}");

        if (is_string($system) && preg_match("/'app_key'\s*=>\s*''/", $system)) {
            $o->warning('A app_key ficou vazia em config/system.php. Gere uma com:');
            $o->hint('php -r "echo bin2hex(random_bytes(32));"');
        }

        $o->line();
        $o->line($o->bold('Próximos passos:'));
        $o->line("  cd {$name}");
        $o->line('  # configure o banco de dados em config/system.php');
        $o->line('  php mucrm migrate');
        $o->line('  # sirva a pasta pelo Apache com mod_rewrite (ex.: XAMPP); o .htaccess já vem pronto');
        $o->line();
        $o->line('Documentação: https://mucrm.com.br/docs');
    }

    private function usage(): void
    {
        $this->output->line('Uso: mucrm new <nome>');
        $this->output->line();
        $this->output->line('Cria um projeto MUCRM na pasta <nome>, dentro da pasta atual, com:');
        $this->output->line('  composer create-project ' . Installer::SKELETON . ' <nome>');
    }
}
