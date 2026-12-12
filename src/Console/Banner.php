<?php

namespace MUCRM\Installer\Console;

/**
 * Logo do MUCRM em texto, com o gradiente azul do logo original.
 *
 * Unicode: letras em blocos (GLYPHS_UNICODE), unidas na hora. ASCII: estilo figlet com as
 * letras compartilhando as bordas (ASCII_LOGO), que funciona em qualquer terminal e fonte.
 */
final class Banner
{
    private const WORD = 'MUCRM';

    private const GLYPHS_UNICODE = [
        'M' => [
            '███╗   ███╗',
            '████╗ ████║',
            '██╔████╔██║',
            '██║╚██╔╝██║',
            '██║ ╚═╝ ██║',
            '╚═╝     ╚═╝',
        ],
        'U' => [
            '██╗   ██╗',
            '██║   ██║',
            '██║   ██║',
            '██║   ██║',
            '╚██████╔╝',
            ' ╚═════╝ ',
        ],
        'C' => [
            ' ██████╗',
            '██╔════╝',
            '██║     ',
            '██║     ',
            '╚██████╗',
            ' ╚═════╝',
        ],
        'R' => [
            '██████╗ ',
            '██╔══██╗',
            '██████╔╝',
            '██╔══██╗',
            '██║  ██║',
            '╚═╝  ╚═╝',
        ],
    ];

    private const ASCII_LOGO = [
        ' __  __ _   _  ____ ____  __  __ ',
        '|  \/  | | | |/ ___|  _ \|  \/  |',
        '| |\/| | | | | |   | |_) | |\/| |',
        '| |  | | |_| | |___|  _ <| |  | |',
        '|_|  |_|\___/ \____|_| \_\_|  |_|',
    ];

    /** Do azul claro (topo) ao azul profundo (base), como no "M" do logo. */
    private const GRADIENT = ['brand-light', 'brand', 'brand', 'brand-dark', 'brand-dark', 'brand-deep'];

    public static function render(Output $output, string $version): void
    {
        $unicode = $output->terminal()->unicode();
        $lines = self::lines($unicode);
        $width = Output::length($lines[0]);

        $output->line();

        // Terminal estreito demais para o logo: só o título.
        if ($output->terminal()->width() - 3 >= $width) {
            foreach ($lines as $i => $line) {
                $color = self::GRADIENT[(int) floor($i * count(self::GRADIENT) / count($lines))];
                $output->line('  ' . $output->style($line, $color, 'bold'));
            }

            $output->line('  ' . $output->style(self::spaced('FRAMEWORK PHP'), 'slate'));
            $output->line();
        } else {
            $width = 36;
        }

        $title = $output->style('MUCRM Framework', 'white', 'bold') . ' ' . $output->style('Installer', 'slate');
        $tag = $output->style($version, 'brand', 'bold');
        $gap = max(2, $width - Output::length($title) - Output::length($tag));

        $output->line('  ' . $title . str_repeat(' ', $gap) . $tag);
        $output->line('  ' . $output->rule($width));
        $output->line();
    }

    /** @return list<string> */
    public static function lines(bool $unicode): array
    {
        if (!$unicode) {
            return self::ASCII_LOGO;
        }

        $glyphs = self::GLYPHS_UNICODE;
        $height = count($glyphs['M']);
        $lines = [];

        for ($row = 0; $row < $height; $row++) {
            $line = '';

            foreach (str_split(self::WORD) as $letter) {
                $line .= $glyphs[$letter][$row];
            }

            $lines[] = $line;
        }

        return $lines;
    }

    /** "FRAMEWORK" → "F R A M E W O R K", como no logo. */
    private static function spaced(string $text): string
    {
        return implode(' ', str_split($text));
    }
}
