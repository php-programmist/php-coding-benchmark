<?php

declare(strict_types=1);

use App\Kernel;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Dotenv\Dotenv;

require __DIR__.'/../vendor/autoload.php';

new Dotenv()->bootEnv(__DIR__.'/../.env');

$environment = $_SERVER['APP_ENV'] ?? 'dev';
$debug = (bool) ($_SERVER['APP_DEBUG'] ?? true);

$kernel = new Kernel(is_string($environment) ? $environment : 'dev', $debug);
$kernel->boot();

$entityManager = $kernel->getContainer()->get('doctrine')->getManager();

assert($entityManager instanceof EntityManagerInterface);

return $entityManager;
