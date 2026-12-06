<?php

namespace MUCRM\Installer\Commands;

use MUCRM\Installer\Console\Banner;
use MUCRM\Installer\Console\Output;
use MUCRM\Installer\Installer;
use MUCRM\Installer\Support\Composer;

/**
 * mucrm about: versão do installer, ambiente (PHP, Composer, sistema, terminal),
 * pacotes do MUCRM e, dentro de um projeto, a versão do framework instalada nele.
 */
final class AboutCommand
{
    public function __construct(private Output $output)
    {
    }

    /** @param list<string> $args */
    public function handle(array $args): int
    {
        $o = $this->output;
        $cwd = getcwd() ?: '.';

        Banner::render($o, Installer::displayVersion());

        $composer = Composer::locate($cwd);

        $o->section('Installer');
        $o->definition('Versão', $o->style(Installer::displayVersion(), 'brand', 'bold'));
        $o->definition('PHP', PHP_VERSION . ' ' . $o->style('(' . PHP_BINARY . ')', 'muted'));
        $o->definition('Composer', $composer === null
            ? $o->style('não encontrado', 'red')
            : $composer->version . ($composer->phpVersion !== null && $composer->phpVersion !== PHP_VERSION
                ? ' ' . $o->style("(PHP {$composer->phpVersion})", 'muted')
                : ''));
        $o->definition('Sistema', $this->system());
        $o->line();

        $o->section('MUCRM Framework');
        $o->definition('Framework', Installer::FRAMEWORK);
        $o->definition('Skeleton', Installer::SKELETON);
        $o->definition('Requisitos', 'PHP ' . preg_replace('/\.0$/', '', Installer::MIN_PHP) . '+, Composer 2');

        if ($project = $this->projectFramework($cwd)) {
            $o->definition('Neste projeto', $o->style($project, 'brand', 'bold'));
        }

        $o->line();

        $terminal = $o->terminal();
        $o->section('Terminal');
        $o->definition('Cores', $terminal->colors() ? "sim ({$terminal->depth()})" : 'não');
        $o->definition('Unicode', $terminal->unicode() ? 'sim' : 'não (ASCII)');
        $o->definition('Animações', $terminal->interactive() ? 'sim' : 'não');
        $o->definition('Largura', $terminal->width() . ' colunas');
        $o->line();

        $o->section('Links');
        $o->definition('Site', $o->style('https://mucrm.com.br', 'brand'));
        $o->definition('Documentação', $o->style('https://mucrm.com.br/docs', 'brand'));
        $o->definition('GitHub', $o->style('https://github.com/devkavod/mucrm-framework', 'brand'));
        $o->line();

        return Installer::SUCCESS;
    }

    /** "Windows 11 (build 26300, AMD64)", "Linux 6.8.0 (x86_64)", "Darwin 24.1.0 (arm64)". */
    private function system(): string
    {
        if (PHP_OS_FAMILY === 'Windows' && preg_match('/build (\d+)(?: \(([^)]+)\))?/', php_uname('v'), $m)) {
            return ($m[2] ?? 'Windows') . " (build {$m[1]}, " . php_uname('m') . ')';
        }

        return PHP_OS_FAMILY . ' ' . php_uname('r') . ' (' . php_uname('m') . ')';
    }

    /** Versão do framework instalada no projeto da pasta atual (vendor/composer/installed.json). */
    private function projectFramework(string $cwd): ?string
    {
        $file = $cwd . '/vendor/composer/installed.json';

        if (!is_file($file)) {
            return null;
        }

        $data = json_decode((string) @file_get_contents($file), true);
        $packages = is_array($data) ? ($data['packages'] ?? $data) : [];

        foreach (is_array($packages) ? $packages : [] as $package) {
            if (is_array($package) && ($package['name'] ?? null) === Installer::FRAMEWORK) {
                return (string) ($package['pretty_version'] ?? $package['version'] ?? '?');
            }
        }

        return null;
    }
}
