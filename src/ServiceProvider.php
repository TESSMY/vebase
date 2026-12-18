<?php

namespace Vecapital\Vebase;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Vecapital\Vebase\Console\InstallCommand;
use Vecapital\Vebase\Exceptions\DiscordReporter;

class ServiceProvider extends \Illuminate\Support\ServiceProvider
{
    public function boot()
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadViewsFrom(__DIR__.'/resources/views', 'vebase');
        $this->publishes([__DIR__.'/config/vebase.php' => config_path('vebase.php')], 'vebase-config');

        $this->callAfterResolving(ExceptionHandler::class, function ($handler) {
            if (method_exists($handler, 'reportable')) {
                $handler->reportable(new DiscordReporter);
            }
        });
    }

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        $this->mergeConfigFrom(__DIR__.'/config/vebase.php', 'vebase');
        $this->registerCommands();
    }

    /**
     * Register the vebase Artisan commands.
     *
     * @return void
     */
    protected function registerCommands()
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
//                InstallCommand::class,
            ]);
        }
    }
}
