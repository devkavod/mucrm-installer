<?php

namespace MUCRM\Installer\Support;

/**
 * Saída do terminal. Cores só quando a saída é um terminal e NO_COLOR não está definido.
 */
final class Output
{
    private bool $colors;

    /**
     * @param resource $stdout
     * @param resource $stderr
     */
    public function __construct(private $stdout = STDOUT, private $stderr = STDERR, ?bool $colors = null)
    {
        $this->colors = $colors ?? self::supportsColors($stdout);
    }

    public function line(string $text = ''): void
    {
        fwrite($this->stdout, $text . PHP_EOL);
    }

    /** Escreve sem quebra de linha (repasse da saída do Composer). */
    public function raw(string $text): void
    {
        fwrite($this->stdout, $text);
        fflush($this->stdout);
    }

    public function info(string $text): void
    {
        $this->line($this->paint('36', '› ') . $text);
    }

    public function success(string $text): void
    {
        $this->line($this->paint('32', '✔ ' . $text));
    }

    public function warning(string $text): void
    {
        fwrite($this->stderr, $this->paint('33', '! ' . $text) . PHP_EOL);
    }

    public function error(string $text): void
    {
        fwrite($this->stderr, $this->paint('31', '✘ ' . $text) . PHP_EOL);
    }

    /** Linha complementar de um erro (sem o marcador). */
    public function hint(string $text): void
    {
        fwrite($this->stderr, '  ' . $text . PHP_EOL);
    }

    public function bold(string $text): string
    {
        return $this->paint('1', $text);
    }

    public function colors(): bool
    {
        return $this->colors;
    }

    private function paint(string $code, string $text): string
    {
        return $this->colors ? "\033[{$code}m{$text}\033[0m" : $text;
    }

    /** @param resource $stream */
    private static function supportsColors($stream): bool
    {
        if (getenv('NO_COLOR') !== false && getenv('NO_COLOR') !== '') {
            return false;
        }

        if (!function_exists('stream_isatty') || !@stream_isatty($stream)) {
            return false;
        }

        if (DIRECTORY_SEPARATOR === '\\') {
            return function_exists('sapi_windows_vt100_support') && @sapi_windows_vt100_support($stream, true);
        }

        return true;
    }
}
