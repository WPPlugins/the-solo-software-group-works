<?php
// bootstrap-blade.php
// Copyright (c) 2026 The Solo Software Group

defined('ABSPATH') || exit;

require_once __DIR__ . '/vendor/autoload.php';

use TSSG\Works\Vendor\Illuminate\Container\Container;
use TSSG\Works\Vendor\Illuminate\Events\Dispatcher;
use TSSG\Works\Vendor\Illuminate\Filesystem\Filesystem;
use TSSG\Works\Vendor\Illuminate\View\Compilers\BladeCompiler;
use TSSG\Works\Vendor\Illuminate\View\Engines\CompilerEngine;
use TSSG\Works\Vendor\Illuminate\View\Engines\EngineResolver;
use TSSG\Works\Vendor\Illuminate\View\Factory;
use TSSG\Works\Vendor\Illuminate\View\FileViewFinder;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\ComponentRegistrar;
use TSSG\Works\Utils\BladeProtection;
use TSSG\Works\Utils\Esc;

/**
 * Build the Blade view factory once, on first use, and memoize it.
 *
 * The factory is only needed when a view is actually rendered. Building
 * it at boot loaded the whole Illuminate view stack and walked the
 * component library on every request, including JSON AJAX requests that
 * render nothing. Deferring it keeps those requests off that path.
 *
 * The three functions in this file are the plugin's only global
 * functions, each prefixed, each declared plainly. No guard is needed:
 * the sibling guard at the top of tssg-works.php returns before this
 * file is required whenever another copy of the plugin is loaded, so a
 * second declaration cannot happen.
 */
function tssg_blade(): Factory
{
    static $factory = null;

    if ($factory !== null) {
        return $factory;
    }

    $container = new Container();

    BladeProtection::ensure();

    $container->singleton('files',  function () { return new Filesystem(); });
    $container->singleton('events', function () { return new Dispatcher(); });
    $container->singleton('blade.compiler', function ($app) {
        $compiler = new BladeCompiler($app['files'], BladeProtection::cacheDir());

        $compiler->prepareStringsForCompilationUsing(
            [BladeProtection::class, 'guard']
        );

        // {{ }} compiles to a call on a class this plugin owns,
        // Esc::html(), which escapes with WordPress's esc_html().
        // Not the global e() helper: the release build renames
        // every vendored function, so a compiled template must not
        // name one.
        $compiler->setEchoFormat('\\' . Esc::class . '::html(%s)');

        return $compiler;
    });

    $resolver = new EngineResolver();
    $resolver->register('blade', function () use ($container) {
        return new CompilerEngine($container['blade.compiler']);
    });

    // Core's templates first, then each installed app's: view
    // names are flat across roots and the first root that has a
    // name wins, which bin/dup-gate.php keeps unambiguous.
    $finder  = new FileViewFinder($container['files'], array_merge([__DIR__ . '/templates'], Apps::templateRoots()));
    $factory = new Factory($resolver, $finder, $container['events']);

    // Every template can name the product; no view carries a
    // fallback literal for it.
    $factory->share('productName', \TSSG\Works\Bootstrap\Edition::name());

    $container->singleton('view', function () use ($factory) {
        return $factory;
    });
    $container->singleton(\TSSG\Works\Vendor\Illuminate\Contracts\View\Factory::class, function () use ($factory) {
        return $factory;
    });

    // Illuminate\View reads the process-wide container on its own:
    // Component::resolve() builds each class component through it
    // and Component::resolveView() asks it for 'view'. So this
    // stays a global, but a global on the plugin's own copy of
    // Illuminate. The release build moves the whole library under
    // TSSG\Works\Vendor, so the static belongs to a class no other
    // plugin or theme ever loads. No facade is set: the one
    // caller that used one, ComponentRegistrar, takes the compiler
    // directly.
    Container::setInstance($container);

    $compiler = $container['blade.compiler'];
    $compiler->anonymousComponentPath(__DIR__ . '/templates/components');

    // Every root's components under the one tssg prefix: a
    // component carries no app segment.
    ComponentRegistrar::registerFromDirectory($compiler, __DIR__ . '/src/Components', 'tssg', 'TSSG\\Works\\Components\\');
    foreach (Apps::componentDirs() as $directory => $namespace) {
        ComponentRegistrar::registerFromDirectory($compiler, $directory, 'tssg', $namespace);
    }

    return $factory;
}

/**
 * Render a Blade view to a string, for a caller that embeds it in
 * something else: a document inside a page, an email body, a login
 * screen slot.
 */
function tssg_works_render_view($view, $data = [])
{
    return tssg_blade()->make($view, $data)->render();
}

/**
 * Print a rendered Blade view.
 *
 * The one place in the plugin a finished document is echoed. The
 * document is already escaped when it arrives here: Blade compiles
 * every {{ }} to Esc::html(), which returns esc_html(), and the only
 * raw {!! !!} prints in the templates wrap esc_url() or
 * nl2br(esc_html()) (SECURITY.md). Escaping the document again would
 * destroy it (wp_kses_post() strips every form, input, button and
 * svg), so the controllers hand the view name and its data here
 * rather than echoing a string themselves.
 */
function tssg_works_display_view(string $view, array $data = []): void
{
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Blade output; every value was escaped where the template printed it, and this is the single print site
    echo tssg_works_render_view($view, $data);
}

