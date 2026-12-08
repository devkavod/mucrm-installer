<?php

namespace MUCRM\Installer\Commands;

use MUCRM\Installer\Console\Banner;
use MUCRM\Installer\Console\Output;
use MUCRM\Installer\Console\Progress;
use MUCRM\Installer\Console\Terminal;
use MUCRM\Installer\Installer;
use MUCRM\Installer\Support\Composer;
use MUCRM\Installer\Support\Filesystem;
use MUCRM\Installer\Support\Process;

/**
 * mucrm new <nome>: cria o projeto com "composer create-project devkavod/mucrm-skeleton <nome>".
 *
 * Nunca mexe em pasta que já existia: se a pasta de destino existe, nada é feito; se a
 * criação falha ou é interrompida, só a pasta criada por esta execução é removida.
 *
 * A saída do Composer vai para um log; as etapas mostradas na tela são as que o próprio
 * Composer anuncia nesse log (nada é simulado). Com --verbose, a saída dele aparece inteira.
 *
 * Stack das views: php (padrão), vue ou react, por --php, --vue, --react ou --stack=; num
 * terminal, sem nenhuma dessas opções, o instalador pergunta. Com vue ou react, roda
 * "php mucrm publish:inertia <stack>" no projeto criado e a home passa a usar a página Welcome.
 */
final class NewCommand
{
    private const NAME_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,99}$/';

    private const WINDOWS_RESERVED = '/^(con|prn|aux|nul|com[0-9]|lpt[0-9])(\..*)?$/i';

    /** Etapas do create-project, na ordem em que o Composer passa por elas. */
    private const STAGES = [
        'skeleton' => 'Baixando o MUCRM Skeleton',
        'resolve' => 'Resolvendo dependências',
        'install' => 'Instalando dependências',
        'autoload' => 'Gerando o autoload',
        'scripts' => 'Executando os scripts do projeto',
    ];

    private bool $interrupted = false;

    private const STACKS = ['php' => 'PHP', 'vue' => 'Vue', 'react' => 'React'];

    /** Stack escolhida (php, vue ou react); null até ser escolhida (php é o padrão). */
    private ?string $stack = null;

    private Progress $progress;

    /** Etapa do Composer em andamento (chave de STAGES). */
    private ?string $stage = null;

    /** @var array{skeleton: ?string, packages: int, installed: int, advisories: int, audited: bool} */
    private array $facts = ['skeleton' => null, 'packages' => 0, 'installed' => 0, 'advisories' => 0, 'audited' => false];

    public function __construct(private Output $output)
    {
        $this->progress = new Progress($output);
    }

    /** @param list<string> $args */
    public function handle(array $args): int
    {
        $name = null;
        $verbose = false;

        foreach ($args as $arg) {
            if (in_array($arg, ['--help', '-h'], true)) {
                Banner::render($this->output, Installer::displayVersion());
                $this->usage();

                return Installer::SUCCESS;
            }

            if (in_array($arg, ['--verbose', '-v', '-vv', '-vvv'], true)) {
                $verbose = true;
                continue;
            }

            if (in_array($arg, ['--php', '--vue', '--react'], true) || str_starts_with($arg, '--stack=')) {
                $stack = strtolower(str_starts_with($arg, '--stack=') ? substr($arg, 8) : substr($arg, 2));

                if (!isset(self::STACKS[$stack])) {
                    return $this->invalid("Stack inválida: {$stack}. Use php, vue ou react.");
                }

                if ($this->stack !== null && $this->stack !== $stack) {
                    return $this->invalid('Escolha só uma stack: php, vue ou react.');
                }

                $this->stack = $stack;
                continue;
            }

            if (str_starts_with($arg, '-')) {
                return $this->invalid("Opção desconhecida: {$arg}");
            }

            if ($name !== null) {
                return $this->invalid('Informe apenas um nome de projeto.');
            }

            $name = $arg;
        }

        Banner::render($this->output, Installer::displayVersion());

        if ($name === null || $name === '') {
            return $this->invalid('Informe o nome do projeto.');
        }

        if ($problem = $this->validateName($name)) {
            $this->output->error("Nome de projeto inválido: \"{$name}\".");
            $this->output->hint($problem);
            $this->output->line();

            return Installer::INVALID;
        }

        $cwd = getcwd();

        if ($cwd === false) {
            return $this->fail('Não foi possível identificar a pasta atual.');
        }

        $target = $cwd . DIRECTORY_SEPARATOR . $name;

        if (file_exists($target) || is_link($target)) {
            return $this->fail(
                "A pasta \"{$name}\" já existe em {$cwd}.",
                'Nada foi alterado. Escolha outro nome ou remova a pasta antes.',
            );
        }

        if (!is_writable($cwd)) {
            return $this->fail("Sem permissão de escrita em {$cwd}.");
        }

        $this->stack ??= $this->askStack();

        $this->output->line('  Criando a aplicação ' . $this->output->style($name, 'white', 'bold') . $this->output->style('...', 'muted'));
        $this->output->line();

        $composer = $this->checkEnvironment($cwd, $name);

        if ($composer === null) {
            return Installer::FAILURE;
        }

        return $this->create($composer, $name, $cwd, $target, $verbose);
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

    private function checkEnvironment(string $cwd, string $name): ?Composer
    {
        if (version_compare(PHP_VERSION, Installer::MIN_PHP, '<')) {
            $this->progress->failed('PHP ' . PHP_VERSION);
            $this->failure('O MUCRM requer PHP ' . Installer::MIN_PHP . ' ou superior. Versão atual: ' . PHP_VERSION);

            return null;
        }

        $this->progress->ok('PHP ' . PHP_VERSION);
        $this->progress->start('Procurando o Composer');

        $composer = Composer::locate($cwd);

        if ($composer === null) {
            $this->progress->fail('Composer não encontrado');
            $this->failure(
                'O Composer 2 é necessário para criar o projeto.',
                ['Instale em https://getcomposer.org/download/ e confira se o comando "composer" está no PATH.'],
            );

            return null;
        }

        if (version_compare($composer->version, Installer::MIN_COMPOSER, '<')) {
            $this->progress->fail("Composer {$composer->version}");
            $this->failure("O MUCRM requer Composer 2. Versão encontrada: {$composer->version}", ['Atualize com: composer self-update --2']);

            return null;
        }

        // O Composer pode rodar com outro PHP (outro executável no PATH); o projeto vai usar esse.
        if ($composer->phpVersion !== null && version_compare($composer->phpVersion, Installer::MIN_PHP, '<')) {
            $this->progress->fail("Composer {$composer->version} (PHP {$composer->phpVersion})");
            $this->failure(
                "O Composer está usando PHP {$composer->phpVersion}; o MUCRM requer PHP " . Installer::MIN_PHP . ' ou superior.',
                ['Ajuste o PATH para que o Composer use um PHP compatível.'],
            );

            return null;
        }

        $usesOtherPhp = $composer->phpVersion !== null && $composer->phpVersion !== PHP_VERSION;
        $this->progress->done("Composer {$composer->version}" . ($usesOtherPhp ? " (PHP {$composer->phpVersion})" : ''));
        $this->progress->ok("Pasta ./{$name} disponível");

        return $composer;
    }

    private function create(Composer $composer, string $name, string $cwd, string $target, bool $verbose): int
    {
        $command = [
            ...$composer->command,
            'create-project',
            Installer::SKELETON,
            $name,
            '--prefer-dist',
            '--remove-vcs',
            '--no-interaction',
        ];

        $startedAt = microtime(true);
        $log = $this->logFile($name);
        $this->trapInterruptions();

        if ($verbose) {
            $command[] = $this->output->terminal()->colors() ? '--ansi' : '--no-ansi';
            $this->output->line();
            $this->output->line('  ' . $this->output->style('$ ' . Process::commandLine(array_slice($command, count($composer->command) - 1)), 'muted'));
            $this->output->line();

            $handle = @fopen($log, 'wb');
            $code = Process::stream($command, $cwd, function (string $chunk) use ($handle): void {
                $this->output->raw($chunk);

                if ($handle !== false) {
                    fwrite($handle, $chunk);
                }
            });

            if ($handle !== false) {
                fclose($handle);
            }

            $this->output->line();
            $stage = 'Instalação pelo Composer';
        } else {
            // --no-progress/--no-ansi: o log fica legível e as linhas, fáceis de reconhecer.
            array_push($command, '--no-progress', '--no-ansi');
            $this->enter('skeleton');

            $code = Process::run(
                $command,
                $cwd,
                $log,
                fn (string $line) => $this->track($line),
                fn () => $this->progress->tick(),
                fn (): bool => $this->interrupted,
            );

            $stage = self::STAGES[$this->stage ?? 'skeleton'];
        }

        $output = (string) @file_get_contents($log);

        if ($this->interrupted) {
            $this->progress->fail();
            $this->report('CANCELADO', 'yellow', 'Instalação interrompida.', null, '', null);
            $this->cleanup($target, $cwd);
            $this->output->line();

            return Installer::INTERRUPTED;
        }

        if ($code !== 0) {
            $this->progress->fail();

            $reason = match (true) {
                $code === null => 'Não foi possível executar o Composer.',
                $code === -1 => 'O Composer foi encerrado antes de terminar a instalação.',
                default => $this->diagnose($output),
            };

            $this->report('ERRO', 'red', "A instalação falhou em: {$stage}.", $reason, $verbose ? '' : $output, $log);
            $this->cleanup($target, $cwd);
            $this->output->line();

            return Installer::FAILURE;
        }

        $this->finishStage();

        return $this->verify($name, $target, $cwd, $log, $startedAt);
    }

    /** Confere o projeto criado e só então anuncia sucesso. */
    private function verify(string $name, string $target, string $cwd, string $log, float $startedAt): int
    {
        $this->progress->start('Verificando a instalação');

        if ($missing = $this->missingFiles($target)) {
            $this->progress->fail();
            $this->report('ERRO', 'red', 'O Composer terminou, mas o projeto ficou incompleto.', 'Faltando: ' . implode(', ', $missing), '', $log);
            $this->cleanup($target, $cwd);
            $this->output->line();

            return Installer::FAILURE;
        }

        // Garante que o engine carrega de verdade antes de anunciar sucesso.
        [$bootCode, $bootOutput] = Process::capture([PHP_BINARY, 'mucrm'], $target);

        if ($bootCode !== 0) {
            $this->progress->fail();
            $this->report('ERRO', 'red', 'O projeto foi criado, mas "php mucrm" falhou.', null, $bootOutput, null);
            $this->output->hint("A pasta {$name} foi mantida para análise.");
            $this->output->line();

            return Installer::FAILURE;
        }

        if ($this->stack !== 'php') {
            $this->progress->done('Engine verificado');
            $label = self::STACKS[$this->stack];
            $this->progress->start("Publicando Inertia + {$label}");

            [$inertiaCode, $inertiaOutput] = Process::capture([PHP_BINARY, 'mucrm', 'publish:inertia', $this->stack], $target);

            if ($inertiaCode !== 0) {
                $this->progress->fail();
                $this->report('ERRO', 'red', "O projeto foi criado, mas \"php mucrm publish:inertia {$this->stack}\" falhou.", null, $inertiaOutput, null);
                $this->output->hint("A pasta {$name} foi mantida para análise.");
                $this->output->line();

                return Installer::FAILURE;
            }

            $this->useWelcomePage($target);
            $this->progress->done("Inertia + {$label} publicado");
            $this->progress->start('Verificando a instalação');
        }

        // A chave fica no .env (skeleton 2.2+) ou, em skeletons antigos, no config/system.php.
        $env = @file_get_contents($target . '/.env');
        $system = @file_get_contents($target . '/config/system.php');
        $keyMissing = is_string($env)
            ? !preg_match('/^APP_KEY=\S+/m', $env)
            : is_string($system) && preg_match("/'app_key'\s*=>\s*''/", $system);

        $this->progress->done($keyMissing ? 'Instalação verificada' : 'Instalação verificada (engine e app_key)');
        @unlink($log);

        $this->success($name, $target, microtime(true) - $startedAt, (bool) $keyMissing);

        return Installer::SUCCESS;
    }

    /** Lê uma linha do log do Composer e avança as etapas conforme o que ele anuncia. */
    private function track(string $line): void
    {
        $line = trim($line);

        if ($line === '') {
            return;
        }

        if (preg_match('/^Installing (\S+) \((.+)\)$/', $line, $m) && $m[1] === Installer::SKELETON) {
            $this->facts['skeleton'] = $m[2];
            $this->progress->update(null, $m[2]);
        } elseif (str_starts_with($line, 'Loading composer repositories') || str_starts_with($line, 'Updating dependencies')) {
            $this->enter('resolve');
        } elseif (preg_match('/^Lock file operations: (\d+) install/', $line, $m)) {
            $this->facts['packages'] = (int) $m[1];
            $this->progress->update(null, "{$m[1]} pacotes");
        } elseif (str_starts_with($line, 'Installing dependencies')) {
            $this->enter('install');
        } elseif (preg_match('/^Package operations: (\d+) install/', $line, $m)) {
            $this->facts['packages'] = (int) $m[1];
            $this->progress->update(null, "0/{$m[1]}");
        } elseif (preg_match('/^- Downloading (\S+)/', $line, $m) && $this->stage === 'install') {
            $this->progress->update(null, "{$this->facts['installed']}/{$this->facts['packages']}  baixando {$m[1]}");
        } elseif (preg_match('/^- Installing (\S+)/', $line, $m) && $this->stage === 'install') {
            $this->facts['installed']++;
            $this->progress->update(null, "{$this->facts['installed']}/{$this->facts['packages']}  {$m[1]}");
        } elseif (preg_match('/^Generating .*autoload/', $line)) {
            $this->enter('autoload');
        } elseif (str_starts_with($line, 'Use the `composer fund`')) {
            // Última linha antes da auditoria de segurança, que consulta o Packagist.
            $this->progress->update(null, 'verificando alertas de segurança');
        } elseif (preg_match('/^Found (\d+) security vulnerability advisor/i', $line, $m)) {
            $this->facts['advisories'] = (int) $m[1];
        } elseif (str_starts_with($line, 'No security vulnerability advisories found')) {
            $this->facts['audited'] = true;
        } elseif (str_starts_with($line, '> ')) {
            $this->enter('scripts');
        }
    }

    /** Passa para a etapa $stage, concluindo a atual. Etapas nunca voltam. */
    private function enter(string $stage): void
    {
        $keys = array_keys(self::STAGES);

        if ($this->stage !== null && array_search($stage, $keys, true) <= array_search($this->stage, $keys, true)) {
            return;
        }

        $this->finishStage();
        $this->stage = $stage;
        $this->progress->start(self::STAGES[$stage]);
    }

    /** Conclui a etapa atual com um rótulo que diz o que foi feito. */
    private function finishStage(): void
    {
        if ($this->stage === null || $this->progress->current() === null) {
            return;
        }

        $packages = $this->facts['packages'];

        $this->progress->done(match ($this->stage) {
            'skeleton' => 'MUCRM Skeleton ' . ($this->facts['skeleton'] ?? '') . ' baixado',
            'resolve' => 'Dependências resolvidas' . ($packages > 0 ? " ({$packages} pacotes)" : ''),
            'install' => $this->facts['installed'] > 0 ? "{$this->facts['installed']} pacotes instalados" : 'Dependências instaladas',
            'autoload' => 'Autoload gerado' . ($this->facts['audited'] ? ', sem alertas de segurança' : ''),
            'scripts' => 'Scripts do projeto executados',
            default => null,
        });
    }

    /** Explica a causa provável a partir da saída do Composer. */
    private function diagnose(string $log): string
    {
        $text = strtolower(Output::strip($log));

        // A ordem importa: "could not find package ... using your PHP version" é problema de PHP.
        return match (true) {
            str_contains($text, 'requires php') || str_contains($text, 'requires ext-')
                || str_contains($text, 'your php version')
                => 'O PHP ou as extensões deste computador não atendem aos requisitos do projeto.',
            str_contains($text, 'could not find package') || str_contains($text, 'could not find a matching version')
                => 'O pacote ' . Installer::SKELETON . ' não foi encontrado. Confira sua conexão e o repositório configurado no Composer.',
            str_contains($text, 'could not be downloaded') || str_contains($text, 'curl error')
                || str_contains($text, 'failed to download') || str_contains($text, 'could not resolve host')
                || str_contains($text, 'timed out') || str_contains($text, 'network')
                => 'Falha de rede ao baixar os pacotes. Confira a conexão (e o proxy, se houver) e tente de novo.',
            str_contains($text, 'requirements could not be resolved')
                => 'As dependências do projeto não puderam ser resolvidas.',
            str_contains($text, 'permission denied') || str_contains($text, 'failed to open stream')
                => 'Erro de permissão ao gravar arquivos. Confira as permissões da pasta atual.',
            default => 'Veja a saída do Composer abaixo.',
        };
    }

    /**
     * Bloco de erro: etiqueta, título, causa provável, últimas linhas da saída original
     * e o caminho do log completo.
     */
    private function report(string $badge, string $color, string $title, ?string $reason, string $details, ?string $log): void
    {
        $o = $this->output;

        $o->line('', true);
        $o->line('  ' . $o->badge($badge, $color, true) . ' ' . $o->errorStyle($title, 'bold'), true);

        if ($reason !== null) {
            $o->line('', true);
            $o->line('  ' . $reason, true);
        }

        $tail = $this->tail($details);

        if ($tail !== []) {
            $o->line('', true);
            $o->line('  ' . $o->errorStyle('Saída do Composer (últimas linhas):', 'muted'), true);

            foreach ($tail as $line) {
                $o->line('  ' . $o->errorStyle($o->symbol('bar'), 'muted') . ' ' . $line, true);
            }
        }

        if ($log !== null && is_file($log)) {
            $o->line('', true);
            $o->line('  ' . $o->errorStyle('Log completo:', 'muted') . ' ' . $log, true);
        }

        $o->line('', true);
    }

    /**
     * Últimas linhas relevantes da saída. Linhas longas são quebradas (não cortadas), para
     * a mensagem do Composer chegar inteira; o log completo fica no arquivo.
     *
     * @return list<string>
     */
    private function tail(string $text, int $count = 12): array
    {
        $width = max(20, $this->output->terminal()->width() - 7);
        $lines = [];

        foreach (preg_split('/\R/', Output::strip($text)) ?: [] as $line) {
            $line = trim($line);

            // Fora: linhas vazias e a sinopse de uso que o Composer imprime depois do erro.
            if ($line === '' || preg_match('/^create-project \[/', $line)) {
                continue;
            }

            $lines[] = $line;
        }

        $wrapped = [];

        foreach (array_slice($lines, -$count) as $line) {
            preg_match_all('/./us', $line, $chars);

            foreach (array_chunk($chars[0], $width) as $chunk) {
                $wrapped[] = implode('', $chunk);
            }
        }

        return $wrapped;
    }

    /** @return list<string> */
    private function missingFiles(string $target): array
    {
        $required = [
            'composer.json',
            'mucrm',
            'public/index.php',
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

        if (Filesystem::removeDirectory($target, $cwd) === []) {
            $this->output->hint('A pasta criada por esta instalação foi removida.');

            return;
        }

        $this->output->warning("Não foi possível remover tudo de {$target}. Remova a pasta manualmente.");
    }

    /**
     * Ctrl+C chega também ao Composer, que é encerrado; aqui o sinal só é anotado, para o
     * instalador esperar o Composer terminar, limpar a pasta e devolver o terminal arrumado.
     */
    private function trapInterruptions(): void
    {
        $flag = function (): void {
            $this->interrupted = true;
        };

        if (function_exists('pcntl_async_signals') && function_exists('pcntl_signal')) {
            pcntl_async_signals(true);
            pcntl_signal(\SIGINT, $flag);
            pcntl_signal(\SIGTERM, $flag);
        } elseif (function_exists('sapi_windows_set_ctrl_handler')) {
            @sapi_windows_set_ctrl_handler(static function () use ($flag): void {
                $flag();
            });
        }
    }

    private function logFile(string $name): string
    {
        return rtrim(sys_get_temp_dir(), '\\/') . DIRECTORY_SEPARATOR
            . 'mucrm-new-' . $name . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.log';
    }

    private function success(string $name, string $target, float $elapsed, bool $keyMissing): void
    {
        $o = $this->output;

        $o->line();
        $o->line('  ' . $o->badge('PRONTO', 'green') . ' ' . $o->style("Aplicação {$name} criada em " . Progress::duration($elapsed) . '.', 'bold'));
        $o->line('  ' . $o->style($target, 'muted'));

        if ($keyMissing) {
            $o->line();
            $o->warning('A app_key ficou vazia. Gere uma com:');
            $o->hint("cd {$name} && php mucrm key:generate");
        }

        if ($this->facts['advisories'] > 0) {
            $o->line();
            $o->warning("O Composer encontrou {$this->facts['advisories']} alerta(s) de segurança nas dependências.");
            $o->hint("Detalhes: cd {$name} && composer audit");
        }

        $o->line();
        $o->section('Próximos passos');
        $o->line();
        $o->line('    ' . $o->style("cd {$name}", 'white', 'bold'));
        $o->line('    ' . $o->style('# configure o banco de dados no .env', 'muted'));
        $o->line('    ' . $o->style('php mucrm migrate', 'white', 'bold'));

        if ($this->stack !== 'php') {
            $o->line('    ' . $o->style('npm install', 'white', 'bold'));
            $o->line('    ' . $o->style('npm run dev', 'white', 'bold') . $o->style('   # em produção: npm run build', 'muted'));
        }

        $o->line('    ' . $o->style('php mucrm serve', 'white', 'bold') . $o->style('   # http://127.0.0.1:8000 (ou pelo Apache/XAMPP)', 'muted'));
        $o->line();
        $o->line('  ' . $o->style('Documentação', 'slate') . '  ' . $o->style('https://mucrm.com.br/docs', 'brand'));
        $o->line();
        $o->line('  ' . $o->style('Bom desenvolvimento com o MUCRM!', 'brand', 'bold'));
        $o->line();
    }

    /**
     * Pergunta a stack quando há um terminal de verdade; fora dele (CI, script), php.
     */
    private function askStack(): string
    {
        if (!$this->output->terminal()->interactive() || !Terminal::isTty(STDIN)) {
            return 'php';
        }

        $o = $this->output;
        $o->line('  ' . $o->style('Stack das views', 'white', 'bold'));
        $o->line('    ' . $o->style('1', 'brand', 'bold') . ') PHP     views .mucrm.php, sem build ' . $o->style('(padrão)', 'muted'));
        $o->line('    ' . $o->style('2', 'brand', 'bold') . ') Vue     Inertia + Vue');
        $o->line('    ' . $o->style('3', 'brand', 'bold') . ') React   Inertia + React');

        $choices = ['' => 'php', '1' => 'php', '2' => 'vue', '3' => 'react', 'php' => 'php', 'vue' => 'vue', 'react' => 'react'];

        while (true) {
            $o->write('  Escolha [1]: ');
            $answer = fgets(STDIN);

            if ($answer === false) {
                $o->line();

                return 'php';
            }

            $answer = strtolower(trim($answer));

            if (isset($choices[$answer])) {
                $o->line();

                return $choices[$answer];
            }
        }
    }

    /**
     * No projeto recém-criado com Vue/React, a home passa a renderizar a página Welcome.
     * Só troca a linha original do skeleton; um handler diferente não é tocado.
     */
    private function useWelcomePage(string $target): void
    {
        $path = $target . '/app/http/web/handlers/home_handler.php';
        $source = is_file($path) ? (string) file_get_contents($path) : '';
        $old = "return \$this->view('home')->title('Bem-vindo ao MUCRM');";

        if (substr_count($source, $old) !== 1) {
            return;
        }

        $eol = str_contains($source, "\r\n") ? "\r\n" : "\n";
        $indent = '        ';
        $new = "\$this->title('Bem-vindo ao MUCRM');" . $eol . $eol
            . $indent . "return inertia('Welcome', [" . $eol
            . $indent . "    'framework' => \\Composer\\InstalledVersions::getPrettyVersion('devkavod/mucrm-framework')," . $eol
            . $indent . ']);';

        $source = str_replace($old, $new, $source);
        $source = str_replace(
            ['Página inicial: renderiza themes/{tema}/home.mucrm.php dentro de _layouts/app.', 'Página inicial: renderiza themes/{tema}/php/home.mucrm.php dentro de _layouts/app.'],
            'Página inicial: a página Welcome do Inertia (themes/{tema}/' . $this->stack . '/pages/Welcome).',
            $source
        );

        file_put_contents($path, $source);
    }

    private function invalid(string $message): int
    {
        $this->output->error($message);
        $this->output->hint('Uso: mucrm new <nome> [--php|--vue|--react] [--verbose]');
        $this->output->line();

        return Installer::INVALID;
    }

    /** Erro antes de qualquer arquivo ser criado. */
    private function fail(string $message, ?string $hint = null): int
    {
        $this->output->error($message);

        if ($hint !== null) {
            $this->output->hint($hint);
        }

        $this->output->line();

        return Installer::FAILURE;
    }

    /** Erro de ambiente, depois da etapa que falhou. @param list<string> $hints */
    private function failure(string $message, array $hints = []): void
    {
        $this->output->line('', true);
        $this->output->line('  ' . $this->output->badge('ERRO', 'red', true) . ' ' . $this->output->errorStyle($message, 'bold'), true);

        foreach ($hints as $hint) {
            $this->output->hint($hint);
        }

        $this->output->line('', true);
    }

    private function usage(): void
    {
        $o = $this->output;

        $o->section('Uso');
        $o->line('    mucrm new <nome> [opções]');
        $o->line();
        $o->section('Opções');
        $o->line('    ' . $o->style('    --php', 'white', 'bold') . '       Stack php: views .mucrm.php, sem build (padrão)');
        $o->line('    ' . $o->style('    --vue', 'white', 'bold') . '       Stack vue: Inertia + Vue (php mucrm publish:inertia vue)');
        $o->line('    ' . $o->style('    --react', 'white', 'bold') . '     Stack react: Inertia + React (php mucrm publish:inertia react)');
        $o->line('    ' . $o->style('    --stack=', 'white', 'bold') . '    O mesmo, por nome: --stack=php|vue|react');
        $o->line('    ' . $o->style('-v, --verbose', 'white', 'bold') . '   Mostra a saída completa do Composer');
        $o->line('    ' . $o->style('    --no-ansi', 'white', 'bold') . '   Sem cores nem animações');
        $o->line();
        $o->line('  Cria a aplicação na pasta <nome>, dentro da pasta atual, com:');
        $o->line('    ' . $o->style('composer create-project ' . Installer::SKELETON . ' <nome>', 'muted'));
        $o->line();
    }
}
