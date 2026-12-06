<?php

namespace MUCRM\Installer\Console;

/**
 * Escrita no terminal com a identidade visual do MUCRM.
 *
 * Paleta tirada do logo: azul da marca (gradiente #0090ff → #0020ff) e cinza-azulado do
 * "GAME FRAMEWORK". Erros e avisos vão para o stderr; o resto, para o stdout.
 * Sem cores (NO_COLOR, --no-ansi, saída redirecionada), os estilos viram texto puro.
 */
final class Output
{
    /** Estilos em 256 cores. */
    private const STYLES_256 = [
        'bold' => '1',
        'brand' => '38;5;33',
        'brand-light' => '38;5;39',
        'brand-dark' => '38;5;27',
        'brand-deep' => '38;5;26',
        'slate' => '38;5;146',
        'muted' => '38;5;245',
        'white' => '97',
        'green' => '38;5;42',
        'red' => '38;5;203',
        'yellow' => '38;5;221',
        'badge-green' => '48;5;35;38;5;16;1',
        'badge-red' => '48;5;160;97;1',
        'badge-yellow' => '48;5;178;38;5;16;1',
    ];

    /** Equivalentes em 16 cores (terminais antigos, console do Linux). */
    private const STYLES_16 = [
        'bold' => '1',
        'brand' => '94',
        'brand-light' => '96',
        'brand-dark' => '94',
        'brand-deep' => '34',
        'slate' => '37',
        'muted' => '90',
        'white' => '97',
        'green' => '32',
        'red' => '91',
        'yellow' => '33',
        'badge-green' => '42;30;1',
        'badge-red' => '41;97;1',
        'badge-yellow' => '43;30;1',
    ];

    private const SYMBOLS_UNICODE = ['ok' => '✓', 'fail' => '✗', 'warn' => '!', 'rule' => '─', 'bar' => '│', 'dot' => '·'];

    private const SYMBOLS_ASCII = ['ok' => '+', 'fail' => 'x', 'warn' => '!', 'rule' => '-', 'bar' => '|', 'dot' => '-'];

    public function __construct(private Terminal $terminal)
    {
    }

    public function terminal(): Terminal
    {
        return $this->terminal;
    }

    /** Aplica estilos ao texto do stdout (ex.: style('ok', 'green', 'bold')). */
    public function style(string $text, string ...$styles): string
    {
        return $this->paint($text, $styles, $this->terminal->colors());
    }

    /** Mesmo que style(), para texto que vai para o stderr. */
    public function errorStyle(string $text, string ...$styles): string
    {
        return $this->paint($text, $styles, $this->terminal->colors(true));
    }

    public function symbol(string $name): string
    {
        return ($this->terminal->unicode() ? self::SYMBOLS_UNICODE : self::SYMBOLS_ASCII)[$name] ?? $name;
    }

    public function write(string $text, bool $stderr = false): void
    {
        $stream = $stderr ? $this->terminal->stderr : $this->terminal->stdout;
        fwrite($stream, $text);
        fflush($stream);
    }

    public function line(string $text = '', bool $stderr = false): void
    {
        $this->write($text . PHP_EOL, $stderr);
    }

    /** Saída do Composer repassada sem mudanças (modo --verbose). */
    public function raw(string $text): void
    {
        $this->write($text);
    }

    public function success(string $text): void
    {
        $this->line('  ' . $this->style($this->symbol('ok'), 'green', 'bold') . ' ' . $text);
    }

    public function error(string $text): void
    {
        $this->line('  ' . $this->errorStyle($this->symbol('fail'), 'red', 'bold') . ' ' . $this->errorStyle($text, 'bold'), true);
    }

    public function warning(string $text): void
    {
        $this->line('  ' . $this->errorStyle($this->symbol('warn'), 'yellow', 'bold') . ' ' . $text, true);
    }

    /** Linha complementar de um erro ou aviso, alinhada ao texto dele. */
    public function hint(string $text): void
    {
        $this->line('    ' . $this->errorStyle($text, 'muted'), true);
    }

    /** Etiqueta com fundo colorido (" PRONTO ", " ERRO "); sem cores, vira "[PRONTO]". */
    public function badge(string $label, string $color, bool $stderr = false): string
    {
        $colors = $this->terminal->colors($stderr);

        return $colors ? $this->paint(" {$label} ", ['badge-' . $color], true) : "[{$label}]";
    }

    /** Linha horizontal com a largura dada. */
    public function rule(int $width): string
    {
        return $this->style(str_repeat($this->symbol('rule'), max(1, $width)), 'muted');
    }

    /** Título de seção (about, help). */
    public function section(string $title): void
    {
        $this->line('  ' . $this->style($title, 'brand', 'bold'));
    }

    /** Linha "Termo ........ valor", com o valor alinhado à direita (about). */
    public function definition(string $term, string $value): void
    {
        $width = $this->contentWidth() - 2;
        $dots = $width - self::length($term) - self::length($value) - 2;
        $filler = $dots > 0 ? ' ' . $this->style(str_repeat('.', $dots), 'muted') . ' ' : ' ';

        $this->line('    ' . $term . $filler . $value);
    }

    /** Largura útil de uma linha com recuo de 2 colunas (máx. 64, alinhada ao logo em telas largas). */
    public function contentWidth(): int
    {
        return min($this->terminal->width() - 1, 66) - 2;
    }

    /** Quantidade de colunas visíveis (sem sequências ANSI; caracteres UTF-8 contam 1). */
    public static function length(string $text): int
    {
        return (int) preg_match_all('/./us', self::strip($text));
    }

    /** Corta o texto para caber em $width colunas, com reticências. */
    public static function fit(string $text, int $width): string
    {
        if ($width <= 0) {
            return '';
        }

        if (self::length($text) <= $width) {
            return $text;
        }

        preg_match_all('/./us', $text, $chars);

        return implode('', array_slice($chars[0], 0, max(0, $width - 3))) . '...';
    }

    /** Remove sequências ANSI. */
    public static function strip(string $text): string
    {
        return (string) preg_replace('/\e\[[0-9;?]*[A-Za-z]/', '', $text);
    }

    /** @param list<string> $styles */
    private function paint(string $text, array $styles, bool $enabled): string
    {
        if (!$enabled || $styles === [] || $text === '') {
            return $text;
        }

        $palette = $this->terminal->depth() >= 256 ? self::STYLES_256 : self::STYLES_16;
        $codes = array_filter(array_map(static fn (string $style): ?string => $palette[$style] ?? null, $styles));

        return $codes === [] ? $text : "\033[" . implode(';', $codes) . 'm' . $text . "\033[0m";
    }
}
