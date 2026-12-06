<?php

namespace MUCRM\Installer\Support;

/**
 * Execução de comandos externos. A linha de comando passa pelo shell do sistema
 * (cmd.exe no Windows, /bin/sh nos demais), para que "composer" funcione também
 * quando é um .bat; cada argumento vai escapado com escapeshellarg().
 */
final class Process
{
    /**
     * Executa o comando e devolve [código de saída, saída (stdout + stderr)].
     *
     * @param list<string> $command
     * @return array{0: int, 1: string}
     */
    public static function capture(array $command, ?string $cwd = null): array
    {
        $output = '';
        $code = self::stream($command, $cwd, static function (string $chunk) use (&$output): void {
            $output .= $chunk;
        });

        return [$code ?? -1, $output];
    }

    /**
     * Executa o comando repassando a saída, linha a linha, para $onOutput.
     * Devolve o código de saída, ou null quando o processo nem pôde ser iniciado.
     * -1 indica processo encerrado sem código de saída (ex.: finalizado à força).
     *
     * @param list<string> $command
     * @param callable(string): void $onOutput
     */
    public static function stream(array $command, ?string $cwd, callable $onOutput): ?int
    {
        $descriptors = [
            0 => ['file', DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null', 'r'],
            1 => ['pipe', 'w'],
        ];

        // stderr vai junto com stdout ("2>&1"): no Windows não há stream_select() para dois pipes.
        $process = @proc_open(self::commandLine($command) . ' 2>&1', $descriptors, $pipes, $cwd);

        if (!is_resource($process)) {
            return null;
        }

        while (true) {
            $chunk = fgets($pipes[1]);

            if ($chunk === false) {
                // EOF, ou leitura interrompida por um sinal (Ctrl+C): o processo filho também
                // recebeu o sinal, e proc_close() espera ele terminar.
                break;
            }

            $onOutput($chunk);
        }

        fclose($pipes[1]);

        return proc_close($process);
    }

    /**
     * Executa o comando gravando a saída (stdout + stderr) em $logFile e, enquanto ele roda,
     * entrega cada linha nova a $onLine e chama $onTick a cada ~50 ms (animação).
     *
     * A saída vai para arquivo, e não para pipe, porque no Windows não há leitura não
     * bloqueante de pipes: com pipe, a animação congelaria enquanto o processo não escreve.
     * Devolve o código de saída, null se o processo nem iniciou, -1 se não houve código.
     *
     * @param list<string> $command
     * @param callable(string): void $onLine
     * @param callable(): void $onTick
     * @param (callable(): bool)|null $interrupted Quando passa a devolver true, o processo
     *        tem 5 s para terminar sozinho (ele também recebeu o Ctrl+C) antes de ser encerrado.
     */
    public static function run(
        array $command,
        ?string $cwd,
        string $logFile,
        callable $onLine,
        callable $onTick,
        ?callable $interrupted = null,
    ): ?int {
        $descriptors = [
            0 => ['file', DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null', 'r'],
            1 => ['file', $logFile, 'w'],
            2 => ['redirect', 1],
        ];

        $process = @proc_open(self::commandLine($command), $descriptors, $pipes, $cwd);

        if (!is_resource($process)) {
            return null;
        }

        $reader = @fopen($logFile, 'rb');
        $offset = 0;
        $buffer = '';
        $interruptedAt = null;

        $drain = static function (bool $final) use (&$reader, &$offset, &$buffer, $onLine): void {
            if ($reader === false) {
                return;
            }

            // fseek a cada leitura: limpa o EOF do stream, para ver o que foi escrito depois.
            fseek($reader, $offset);
            $chunk = (string) stream_get_contents($reader);
            $offset += strlen($chunk);
            $buffer .= $chunk;

            while (($pos = strpos($buffer, "\n")) !== false) {
                $onLine(rtrim(substr($buffer, 0, $pos), "\r"));
                $buffer = substr($buffer, $pos + 1);
            }

            if ($final && $buffer !== '') {
                $onLine(rtrim($buffer, "\r"));
                $buffer = '';
            }
        };

        while (true) {
            $status = proc_get_status($process);
            $drain(false);

            if (!$status['running']) {
                // O código só vem na primeira leitura depois do fim; proc_close() devolveria -1.
                $code = $status['exitcode'];
                break;
            }

            if ($interrupted !== null && $interrupted()) {
                $interruptedAt ??= microtime(true);

                if (microtime(true) - $interruptedAt > 5) {
                    proc_terminate($process);
                }
            }

            $onTick();
            usleep(50000);
        }

        $drain(true);

        if ($reader !== false) {
            fclose($reader);
        }

        proc_close($process);

        return $code;
    }

    /**
     * Monta a linha de comando, com aspas só onde precisa. No Windows isso não é estética:
     * um .bat chamado entre aspas ("composer") recebe %~dp0 errado e não acha o composer.phar.
     *
     * @param list<string> $command
     */
    public static function commandLine(array $command): string
    {
        $safe = DIRECTORY_SEPARATOR === '\\' ? '/^[A-Za-z0-9_.\/:=@+,\\\\-]+$/' : '/^[A-Za-z0-9_.\/:=@+,-]+$/';

        return implode(' ', array_map(
            static fn (string $arg): string => preg_match($safe, $arg) ? $arg : escapeshellarg($arg),
            $command,
        ));
    }
}
