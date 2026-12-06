<?php

namespace MUCRM\Installer;

use Composer\InstalledVersions;
use MUCRM\Installer\Commands\NewCommand;
use MUCRM\Installer\Support\Output;

/**
 * Ponto de entrada do binário "mucrm": interpreta argv e despacha para o comando.
 */
final class Installer
{
    public const SUCCESS = 0;
    public const FAILURE = 1;
    public const INVALID = 2;
    public const INTERRUPTED = 130;

    public const PACKAGE = 'devkavod/mucrm-installer';
    public const SKELETON = 'devkavod/mucrm-skeleton';
    public const MIN_PHP = '8.1.0';
    public const MIN_COMPOSER = '2.0.0';

    public function __construct(private ?Output $output = null)
    {
        $this->output ??= new Output();
    }

    /** @param list<string> $argv */
    public function run(array $argv): int
    {
        $args = array_slice($argv, 1);
        $command = $args[0] ?? null;

        if ($command === null || in_array($command, ['help', '--help', '-h'], true)) {
            $this->help();

            return self::SUCCESS;
        }

        if (in_array($command, ['--version', '-V'], true)) {
            $this->output->line('MUCRM Installer ' . self::version());

            return self::SUCCESS;
        }

        if ($command === 'new') {
            return (new NewCommand($this->output))->handle(array_slice($args, 1));
        }

        $this->output->error("Comando desconhecido: {$command}");

        // Comandos do projeto (migrate, make:model...) são do "php mucrm" local, não do instalador.
        if (is_file(getcwd() . DIRECTORY_SEPARATOR . 'mucrm')) {
            $this->output->hint("Dentro de um projeto, use o CLI dele: php mucrm {$command}");
        } else {
            $this->output->hint('Para criar um projeto: mucrm new <nome>');
        }

        return self::INVALID;
    }

    public static function version(): string
    {
        if (class_exists(InstalledVersions::class) && InstalledVersions::isInstalled(self::PACKAGE)) {
            return (string) InstalledVersions::getPrettyVersion(self::PACKAGE);
        }

        return 'dev';
    }

    private function help(): void
    {
        $o = $this->output;

        $o->line($o->bold('MUCRM Installer') . ' ' . self::version());
        $o->line();
        $o->line('Uso:');
        $o->line('  mucrm new <nome>     Cria um projeto MUCRM na pasta <nome>');
        $o->line('  mucrm --version      Mostra a versão do instalador');
        $o->line('  mucrm --help         Mostra esta ajuda');
        $o->line();
        $o->line('O projeto é criado com: composer create-project ' . self::SKELETON . ' <nome>');
        $o->line('Dentro do projeto, os comandos do framework ficam em: php mucrm');
    }
}
