<?php

// Bootstrap exclusively the disposable Compose databases, never a remote database.
require dirname(__DIR__).'/vendor/autoload.php';

use App\Kernel;
use Doctrine\ORM\Tools\SchemaTool;

$url = parse_url(getenv('DATABASE_URL') ?: '');
if (($url['host'] ?? '') !== 'db' || ($url['path'] ?? '') !== '/study_local') {
    throw new RuntimeException('Local initialization requires the Compose study_local database.');
}

foreach (['dev', 'test'] as $environment) {
    $kernel = new Kernel($environment, true);
    $kernel->boot();
    $registry = $kernel->getContainer()->get('doctrine');
    $manager = $registry->getManager();
    $connection = $manager->getConnection();
    if ($environment === 'dev') {
        $exists = $connection->fetchOne("SELECT 1 FROM pg_database WHERE datname = 'study_local_test'");
        if (!$exists) {
            $connection->executeStatement('CREATE DATABASE study_local_test');
        }
    }
    if ($connection->createSchemaManager()->listTableNames() === []) {
        (new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
        echo "Created empty local schema for {$environment}.\n";
    }
    $kernel->shutdown();
}
