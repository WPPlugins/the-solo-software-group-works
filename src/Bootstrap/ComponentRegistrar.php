<?php
// src/Bootstrap/ComponentRegistrar.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\Support\Str;
use TSSG\Works\Vendor\Illuminate\View\Compilers\BladeCompiler;

/**
 * Registers every class component in a directory with the Blade
 * compiler under one prefix, by alias only: Blade resolves and
 * loads the class the first time the component is rendered, so
 * this does not pull the whole component library into memory on
 * every request just to map names. The bootstrap calls it once for
 * core and once per installed app with that root's namespace, all
 * under the tssg prefix, because components carry no app segment
 * (CLAUDE.md, Naming); bin/dup-gate.php refuses a basename two
 * roots both ship.
 */
final class ComponentRegistrar
{
    public static function registerFromDirectory(BladeCompiler $compiler, string $directory, string $prefix, string $namespace): void
    {
        if (!is_dir($directory)) {
            return;
        }

        foreach (glob($directory . '/*.php') as $file) {
            $base = basename($file, '.php');

            $compiler->component($namespace . $base, $prefix . '.' . Str::kebab($base));
        }
    }
}
