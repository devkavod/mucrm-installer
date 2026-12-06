<?php

namespace MUCRM\Installer;

use Composer\InstalledVersions;
use MUCRM\Installer\Commands\AboutCommand;
use MUCRM\Installer\Commands\NewCommand;
use MUCRM\Installer\Console\Banner;
use MUCRM\Installer\Console\Output;
use MUCRM\Installer\Console\Terminal;

/**
 * Ponto de entrada do binário "mucrm": interpreta argv e despacha para o comando.
 *
 * Opções globais: --ansi (força cores) e --no-ansi (sem cores nem animação), em qualquer posição.
 */
final class Installer
{
    public const SUCCESS = 0;
    public const FAILURE = 1;
    public const INVALID = 2;
    public const INTERRUPTED = 130;

    public const NAME = 'MUCRM Framework Installer';
    public const PACKAGE = 'devkavod/mucrm-installer';
    public const SKELETON = 'devkavod/mucrm-skeleton';
    public const FRAMEWORK = 'devkavod/mucrm-framework';
    public const MIN_PHP = '8.1.0';
    public const MIN_COMPOSER = '2.0.0';

    public function __construct(private ?Output $output = null)
    {
    }

    /** @param list<string> $argv */
    public function run(array $argv): int
    {
        $args = $this->globalOptions(array_slice($argv, 1));
        $output = $this->output;
        $command = $args[0] ?? null;

        if ($command === null || in_array($command, ['help', '--help', '-h'], true)) {
            $this->help($output);

            return self::SUCCESS;
        }

        if (in_array($command, ['--version', '-V'], true)) {
            $output->line($output->style(self::NAME, 'white', 'bold') . ' ' . $output->style(self::displayVersion(), 'brand', 'bold'));

            return self::SUCCESS;
        }

        if ($command === 'new') {
            return (new NewCommand($output))->handle(array_slice($args, 1));
        }

        if ($command === 'about') {
            return (new AboutCommand($output))->handle(array_slice($args, 1));
        }

        $output->error("Comando desconhecido: {$command}");

        // Comandos do projeto (migrate, make:model...) são do "php mucrm" local, não do instalador.
        if (is_file(getcwd() . DIRECTORY_SEPARATOR . 'mucrm')) {
            $output->hint("Dentro de um projeto, use o CLI dele: php mucrm {$command}");
        } else {
            $output->hint('Para criar um projeto: mucrm new <nome>   ·   Ajuda: mucrm --help');
        }

        return self::INVALID;
    }

    /** Versão instalada do pacote, como o Composer a registrou (ex.: 1.1.0), ou "dev". */
    public static function version(): string
    {
        if (class_exists(InstalledVersions::class) && InstalledVersions::isInstalled(self::PACKAGE)) {
            return ltrim((string) InstalledVersions::getPrettyVersion(self::PACKAGE), 'vV');
        }

        return 'dev';
    }

    /** Versão para exibir: "v1.1.0", ou "dev-main"/"dev" fora de uma tag. */
    public static function displayVersion(): string
    {
        $version = self::version();

        return preg_match('/^\d/', $version) ? 'v' . $version : $version;
    }

    /**
     * Separa --ansi/--no-ansi dos argumentos e cria a saída de acordo.
     *
     * @param list<string> $args
     * @return list<string>
     */
    private function globalOptions(array $args): array
    {
        $overrides = [];
        $rest = [];

        foreach ($args as $arg) {
            if ($arg === '--no-ansi') {
                $overrides = ['ansi' => false, 'colors' => false, 'interactive' => false];
            } elseif ($arg === '--ansi') {
                $overrides = ['ansi' => true, 'colors' => true];
            } else {
                $rest[] = $arg;
            }
        }

        $this->output ??= new Output(new Terminal(STDOUT, STDERR, $overrides));

        return $rest;
    }

    private function help(Output $o): void
    {
        Banner::render($o, self::displayVersion());

        $o->section('Uso');
        $o->line('    mucrm <comando> [opções]');
        $o->line();
        $o->section('Comandos');
        $this->row($o, 'new <nome>', 'Cria uma aplicação MUCRM na pasta <nome>');
        $this->row($o, 'about', 'Mostra o installer, o ambiente e os links do MUCRM');
        $this->row($o, 'help', 'Mostra esta ajuda');
        $o->line();
        $o->section('Opções');
        $this->row($o, '-V, --version', 'Mostra a versão do installer');
        $this->row($o, '-v, --verbose', 'Mostra a saída completa do Composer (new)');
        $this->row($o, '    --no-ansi', 'Sem cores nem animações');
        $this->row($o, '    --ansi', 'Força cores');
        $o->line();
        $o->line('  Dentro de um projeto, os comandos do framework ficam em ' . $o->style('php mucrm', 'white', 'bold') . '.');
        $o->line();
    }

    private function row(Output $o, string $name, string $description): void
    {
        $o->line('    ' . $o->style(str_pad($name, 16), 'white', 'bold') . $description);
    }
}
