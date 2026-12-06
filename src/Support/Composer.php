<?php

namespace MUCRM\Installer\Support;

/**
 * Localiza o Composer e identifica a versão dele e a do PHP que ele usa
 * (que pode não ser o mesmo PHP que está rodando o instalador).
 */
final class Composer
{
    /**
     * @param list<string> $command Prefixo da linha de comando (ex.: ['composer'] ou [php, composer.phar]).
     */
    public function __construct(
        public readonly array $command,
        public readonly string $version,
        public readonly ?string $phpVersion,
    ) {
    }

    /**
     * Procura, nesta ordem: COMPOSER_BINARY (definido pelo próprio Composer quando ele
     * executa o instalador), composer.phar na pasta atual e "composer" no PATH.
     */
    public static function locate(string $cwd): ?self
    {
        foreach (self::candidates($cwd) as $command) {
            [$code, $output] = Process::capture([...$command, '--version', '--no-ansi', '--no-interaction'], $cwd);

            if ($code !== 0 || !preg_match('/Composer (?:version )?v?(\d+\.\d+\.\d+)/i', $output, $composer)) {
                continue;
            }

            $php = preg_match('/PHP version (\d+\.\d+\.\d+)/i', $output, $match) ? $match[1] : null;

            return new self($command, $composer[1], $php);
        }

        return null;
    }

    /** @return list<list<string>> */
    private static function candidates(string $cwd): array
    {
        $candidates = [];
        $binary = getenv('COMPOSER_BINARY');

        if (is_string($binary) && $binary !== '' && is_file($binary)) {
            $candidates[] = [PHP_BINARY, $binary];
        }

        if (is_file($cwd . DIRECTORY_SEPARATOR . 'composer.phar')) {
            $candidates[] = [PHP_BINARY, $cwd . DIRECTORY_SEPARATOR . 'composer.phar'];
        }

        $candidates[] = ['composer'];

        return $candidates;
    }
}
