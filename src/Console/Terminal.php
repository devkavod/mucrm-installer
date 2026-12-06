<?php

namespace MUCRM\Installer\Console;

/**
 * O que o terminal suporta: sequências ANSI, cores, Unicode, animação e largura.
 *
 * Tudo é detectado uma vez, na criação. $overrides força valores (opções --ansi e
 * --no-ansi, testes): chaves ansi, colors, interactive, unicode, depth e width.
 */
final class Terminal
{
    /** @var resource */
    public $stdout;

    /** @var resource */
    public $stderr;

    private bool $ansi;
    private bool $colors;
    private bool $stderrColors;
    private bool $interactive;
    private bool $unicode;
    private int $depth;
    private ?int $fixedWidth;
    private ?int $width = null;
    private float $widthCheckedAt = 0.0;

    /**
     * @param resource $stdout
     * @param resource $stderr
     * @param array{ansi?: bool, colors?: bool, interactive?: bool, unicode?: bool, depth?: int, width?: int} $overrides
     */
    public function __construct($stdout = STDOUT, $stderr = STDERR, array $overrides = [])
    {
        $this->stdout = $stdout;
        $this->stderr = $stderr;

        $windows = DIRECTORY_SEPARATOR === '\\';
        $dumb = getenv('TERM') === 'dumb';
        $tty = self::isTty($stdout);
        $stderrTty = self::isTty($stderr);

        // No Windows 10+ o console só interpreta ANSI depois de ligar o modo VT.
        $vt = $tty && (!$windows || self::enableWindowsVt($stdout));
        $stderrVt = $stderrTty && (!$windows || self::enableWindowsVt($stderr));

        $this->ansi = $overrides['ansi'] ?? ($vt && !$dumb);
        $this->colors = $overrides['colors'] ?? ($this->ansi && !self::noColor());
        $this->stderrColors = isset($overrides['colors']) ? $overrides['colors'] : ($stderrVt && !$dumb && !self::noColor());
        $this->interactive = $overrides['interactive'] ?? ($tty && !$dumb && !self::isCi());
        $this->unicode = $overrides['unicode'] ?? self::detectUnicode($windows);
        $this->depth = $overrides['depth'] ?? self::detectDepth($windows);
        $this->fixedWidth = $overrides['width'] ?? null;

        if ($this->interactive && function_exists('pcntl_signal') && defined('SIGWINCH')) {
            // Redimensionamento: a largura é lida de novo no próximo desenho.
            pcntl_async_signals(true);
            pcntl_signal(SIGWINCH, function (): void {
                $this->widthCheckedAt = 0.0;
            });
        }
    }

    /** Aceita sequências de controle (limpar linha, esconder cursor). */
    public function ansi(): bool
    {
        return $this->ansi;
    }

    /** Usa cores no stdout (falso com NO_COLOR, --no-ansi ou saída redirecionada). */
    public function colors(bool $stderr = false): bool
    {
        return $stderr ? $this->stderrColors : $this->colors;
    }

    /** Pode animar (saída é um terminal de verdade, fora de CI). */
    public function interactive(): bool
    {
        return $this->interactive;
    }

    /** Pode usar símbolos Unicode (✓, ⠋, ─); senão, só ASCII. */
    public function unicode(): bool
    {
        return $this->unicode;
    }

    /** 256 ou 16 cores. */
    public function depth(): int
    {
        return $this->depth;
    }

    /** Largura em colunas; relida a cada 2 s (ou no SIGWINCH) para acompanhar redimensionamento. */
    public function width(): int
    {
        if ($this->fixedWidth !== null) {
            return $this->fixedWidth;
        }

        $now = microtime(true);

        if ($this->width === null || ($this->interactive && $now - $this->widthCheckedAt > 2.0)) {
            $this->width = max(40, self::detectWidth($this->interactive) ?? 80);
            $this->widthCheckedAt = $now;
        }

        return $this->width;
    }

    /** Dá para restaurar o terminal se o usuário apertar Ctrl+C (então é seguro esconder o cursor). */
    public function canTrapInterrupts(): bool
    {
        return function_exists('pcntl_signal') || function_exists('sapi_windows_set_ctrl_handler');
    }

    /** @param resource $stream */
    public static function isTty($stream): bool
    {
        if (function_exists('stream_isatty')) {
            return @stream_isatty($stream);
        }

        return function_exists('posix_isatty') && @posix_isatty($stream);
    }

    /** @param resource $stream */
    private static function enableWindowsVt($stream): bool
    {
        return function_exists('sapi_windows_vt100_support') && @sapi_windows_vt100_support($stream, true);
    }

    private static function noColor(): bool
    {
        $value = getenv('NO_COLOR');

        return $value !== false && $value !== '';
    }

    private static function isCi(): bool
    {
        $value = getenv('CI');

        return $value !== false && $value !== '' && $value !== '0' && strtolower($value) !== 'false';
    }

    private static function detectUnicode(bool $windows): bool
    {
        if ($windows) {
            // O console clássico (conhost com fonte raster/Consolas) não tem vários desses glifos;
            // Windows Terminal, VS Code, ConEmu, JetBrains e mintty têm.
            return getenv('WT_SESSION') !== false
                || getenv('TERM_PROGRAM') !== false
                || getenv('ConEmuANSI') === 'ON'
                || getenv('TERMINAL_EMULATOR') !== false;
        }

        if (getenv('TERM') === 'linux') {
            return false; // console de texto do Linux: fonte sem braille e símbolos
        }

        foreach (['LC_ALL', 'LC_CTYPE', 'LANG'] as $name) {
            $value = getenv($name);

            if (is_string($value) && $value !== '') {
                return (bool) preg_match('/utf-?8/i', $value);
            }
        }

        return false;
    }

    private static function detectDepth(bool $windows): int
    {
        $term = (string) getenv('TERM');
        $colorterm = strtolower((string) getenv('COLORTERM'));

        if ($windows
            || str_contains($term, '256')
            || in_array($colorterm, ['truecolor', '24bit'], true)
            || getenv('TERM_PROGRAM') !== false
        ) {
            return 256;
        }

        return 16;
    }

    private static function detectWidth(bool $interactive): ?int
    {
        $columns = getenv('COLUMNS');

        if (is_string($columns) && ctype_digit($columns) && (int) $columns > 0) {
            return (int) $columns;
        }

        if (!$interactive || !function_exists('shell_exec')) {
            return null;
        }

        if (DIRECTORY_SEPARATOR === '\\') {
            // "mode con" lista linhas e colunas, nessa ordem, em qualquer idioma do Windows.
            $output = (string) @shell_exec('mode con 2>NUL');

            return preg_match_all('/:\s*(\d+)/', $output, $matches) >= 2 ? (int) $matches[1][1] : null;
        }

        $size = (string) @shell_exec('stty size < /dev/tty 2>/dev/null');

        if (preg_match('/^\d+\s+(\d+)$/', trim($size), $match)) {
            return (int) $match[1];
        }

        $cols = trim((string) @shell_exec('tput cols 2>/dev/null'));

        return ctype_digit($cols) ? (int) $cols : null;
    }
}
