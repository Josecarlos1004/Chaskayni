<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();

        $conexion = config('database.default');
        $baseDatos = config('database.connections.mysql.database');

        if ($conexion !== 'mysql' || $baseDatos !== 'chaskayni_pruebas') {
            throw new RuntimeException(
                'Las pruebas solo pueden ejecutarse con MySQL en la base chaskayni_pruebas.'
            );
        }

        return $app;
    }
}
