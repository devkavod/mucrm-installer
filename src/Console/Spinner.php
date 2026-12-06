<?php

namespace MUCRM\Installer\Console;

/**
 * Linha animada redesenhada no lugar ("\r"). Só anima em terminal interativo; fora dele
 * (CI, saída redirecionada) não escreve nada, e quem chama imprime só o resultado.
 *
 * Com ANSI, a linha é limpa com ESC[2K e o cursor fica escondido durante a animação;
 * sem ANSI (console antigo do Windows), a linha anterior é coberta com espaços.
 */
final class Spinner
{
    private const FRAMES_UNICODE = ['⠋', '⠙', '⠹', '⠸', '⠼', '⠴', '⠦', '⠧', '⠇', '⠏'];

    private const FRAMES_ASCII = ['|', '/', '-', '\\'];

    /** Intervalo mínimo entre quadros, em segundos. */
    private const INTERVAL = 0.08;

    private int $frame = 0;
    private float $drawnAt = 0.0;
    private int $drawnLength = 0;
    private bool $cursorHidden = false;
    private bool $restoreRegistered = false;

    public function __construct(private Output $output)
    {
    }

    /**
     * Desenha o próximo quadro: "⠋ rótulo  detalhe ........ tempo". Chamadas mais rápidas
     * que INTERVAL são ignoradas, salvo com $force.
     */
    public function draw(string $label, string $detail = '', ?float $elapsed = null, bool $force = false): void
    {
        $terminal = $this->output->terminal();

        if (!$terminal->interactive()) {
            return;
        }

        $now = microtime(true);

        if (!$force && $now - $this->drawnAt < self::INTERVAL) {
            return;
        }

        $this->drawnAt = $now;
        $frames = $terminal->unicode() ? self::FRAMES_UNICODE : self::FRAMES_ASCII;
        $frame = $frames[$this->frame++ % count($frames)];

        $width = $this->output->contentWidth();
        $time = $elapsed === null ? '' : Progress::duration($elapsed);
        $room = $width - 2 - Output::length($label) - ($time === '' ? 0 : Output::length($time) + 2);
        $detail = $detail === '' || $room < 8 ? '' : Output::fit($detail, $room - 2);

        $plain = $frame . ' ' . $label . ($detail === '' ? '' : '  ' . $detail);
        $gap = max(2, $width - Output::length($plain) - Output::length($time));

        $line = '  ' . $this->output->style($frame, 'brand', 'bold') . ' ' . $label
            . ($detail === '' ? '' : '  ' . $this->output->style($detail, 'muted'))
            . ($time === '' ? '' : str_repeat(' ', $gap) . $this->output->style($time, 'muted'));

        $this->hideCursor();
        $this->output->write($this->eraser() . $line);
        $this->drawnLength = Output::length($line);
    }

    /** Apaga a linha da animação e devolve o cursor. */
    public function clear(): void
    {
        if ($this->drawnLength === 0) {
            return;
        }

        $this->output->write($this->eraser());
        $this->drawnLength = 0;
        $this->showCursor();
    }

    private function eraser(): string
    {
        if ($this->output->terminal()->ansi()) {
            return "\r\033[2K";
        }

        return $this->drawnLength > 0 ? "\r" . str_repeat(' ', $this->drawnLength) . "\r" : "\r";
    }

    private function hideCursor(): void
    {
        $terminal = $this->output->terminal();

        // Só esconde se der para devolver: com Ctrl+C sem tratamento, o cursor sumiria do terminal.
        if ($this->cursorHidden || !$terminal->ansi() || !$terminal->canTrapInterrupts()) {
            return;
        }

        if (!$this->restoreRegistered) {
            register_shutdown_function(fn () => $this->showCursor());
            $this->restoreRegistered = true;
        }

        $this->output->write("\033[?25l");
        $this->cursorHidden = true;
    }

    private function showCursor(): void
    {
        if ($this->cursorHidden) {
            $this->output->write("\033[?25h");
            $this->cursorHidden = false;
        }
    }
}
