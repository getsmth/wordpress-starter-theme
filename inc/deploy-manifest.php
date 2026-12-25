<?php
/**
 * Deploy manifest generator — runs at deploy time AND at request time.
 *
 * Schema 1 = { sha, generated_at, file_count, files: { relpath: sha256 } }.
 *
 * Rules in inc/deploy-manifest-rules.json. Loaded by deploy-info.php at
 * runtime; executed directly by CI (`php inc/deploy-manifest.php --root . --sha $GITHUB_SHA`).
 */

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

const WPS_DEPLOY_MANIFEST_SCHEMA = 1;

function wps_deploy_manifest_theme_path(string $themeRoot, string $relative): string {
    return rtrim($themeRoot, "/\\") . DIRECTORY_SEPARATOR . ltrim($relative, "/\\");
}

/**
 * @return array{exclude_dirs: array<string, true>, exclude_files: array<string, true>, allowed_exts: array<string, true>}
 */
function wps_deploy_manifest_rules(string $themeRoot): array {
    $file = wps_deploy_manifest_theme_path($themeRoot, 'inc/deploy-manifest-rules.json');
    $json = is_readable($file) ? file_get_contents($file) : false;
    $data = is_string($json) ? json_decode($json, true) : null;

    $excludeDirs  = is_array($data['exclude_dirs']  ?? null) ? $data['exclude_dirs']  : [];
    $excludeFiles = is_array($data['exclude_files'] ?? null) ? $data['exclude_files'] : [];
    $allowedExts  = is_array($data['allowed_exts']  ?? null) ? $data['allowed_exts']  : [];

    $strings = static fn (array $v): array => array_values(array_filter($v, static fn ($s) => is_string($s) && $s !== ''));

    return [
        'exclude_dirs'  => array_fill_keys($strings($excludeDirs), true),
        'exclude_files' => array_fill_keys($strings($excludeFiles), true),
        'allowed_exts'  => array_fill_keys(array_map('strtolower', $strings($allowedExts)), true),
    ];
}

/**
 * @return list<string>
 */
function wps_deploy_manifest_paths(string $themeRoot): array {
    $root = rtrim($themeRoot, "/\\") . DIRECTORY_SEPARATOR;
    $rules = wps_deploy_manifest_rules($themeRoot);
    $excludeDirs  = $rules['exclude_dirs'];
    $excludeFiles = $rules['exclude_files'];
    $allowedExts  = $rules['allowed_exts'];

    $directory = new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS);
    $filter = new RecursiveCallbackFilterIterator(
        $directory,
        static function (SplFileInfo $current) use ($root, $excludeDirs, $excludeFiles, $allowedExts): bool {
            $relative = str_replace('\\', '/', substr($current->getPathname(), strlen($root)));

            if ($current->isDir()) {
                $dirName = $current->getFilename();
                return !isset($excludeDirs[$relative]) && !isset($excludeDirs[$dirName]) && strpos($dirName, '.') !== 0;
            }
            if (!$current->isFile()) {
                return false;
            }
            if (isset($excludeFiles[$relative]) || isset($excludeFiles[$current->getFilename()])) {
                return false;
            }
            $ext = strtolower(pathinfo($relative, PATHINFO_EXTENSION));
            return isset($allowedExts[$ext]);
        }
    );

    $paths = [];
    foreach (new RecursiveIteratorIterator($filter) as $file) {
        if (!$file instanceof SplFileInfo) continue;
        $paths[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root)));
    }
    sort($paths);
    return $paths;
}

/**
 * @return array<string, mixed>
 */
function wps_deploy_manifest_build(string $themeRoot, string $sha): array {
    $root  = rtrim($themeRoot, "/\\") . DIRECTORY_SEPARATOR;
    $files = [];

    foreach (wps_deploy_manifest_paths($themeRoot) as $relative) {
        $hash = hash_file('sha256', $root . $relative);
        if (is_string($hash)) {
            $files[$relative] = $hash;
        }
    }
    ksort($files);

    return [
        'schema'       => WPS_DEPLOY_MANIFEST_SCHEMA,
        'sha'          => $sha,
        'generated_at' => gmdate('Y-m-d\\TH:i:s\\Z'),
        'file_count'   => count($files),
        'files'        => $files,
    ];
}

/**
 * @param array<int, string> $argv
 */
function wps_deploy_manifest_cli(array $argv): int {
    $root = getcwd() ?: '.';
    $sha  = getenv('GITHUB_SHA') ?: '';

    foreach ($argv as $i => $arg) {
        if ($arg === '--root' && isset($argv[$i + 1])) $root = $argv[$i + 1];
        if ($arg === '--sha'  && isset($argv[$i + 1])) $sha  = $argv[$i + 1];
    }

    echo json_encode(wps_deploy_manifest_build($root, $sha), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    return 0;
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    exit(wps_deploy_manifest_cli($argv));
}
