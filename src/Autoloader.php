<?php

namespace App;

/**
 * Minimal PSR-4 autoloader for the App\ namespace (no Composer autoloader is used).
 */
class Autoloader
{
    private $baseDir;

    public function __construct($baseDir)
    {
        $this->baseDir = rtrim($baseDir, '/\\');
    }

    public function register()
    {
        spl_autoload_register([$this, 'load']);
    }

    public function load($class)
    {
        if (!str_starts_with($class, 'App\\')) {
            return;
        }

        $file = $this->baseDir . '/' . str_replace('\\', '/', substr($class, 4)) . '.php';

        if (is_file($file)) {
            require $file;
        }
    }
}
