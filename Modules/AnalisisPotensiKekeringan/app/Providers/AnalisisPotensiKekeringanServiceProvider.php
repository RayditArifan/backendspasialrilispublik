<?php

namespace Modules\AnalisisPotensiKekeringan\Providers;

use Modules\AnalisisPotensiKekeringan\Console\Commands\ProsesRasterPotensiKekeringanCommand;
use Nwidart\Modules\Support\ModuleServiceProvider;

class AnalisisPotensiKekeringanServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'AnalisisPotensiKekeringan';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'analisispotensikekeringan';

    /**
     * Command classes to register.
     *
     * @var string[]
     */
    protected array $commands = [
        ProsesRasterPotensiKekeringanCommand::class,
    ];

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        RouteServiceProvider::class,
    ];
}
