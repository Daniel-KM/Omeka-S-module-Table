<?php declare(strict_types=1);

namespace Table\Service\DataType;

use Laminas\ServiceManager\Factory\AbstractFactoryInterface;
use Psr\Container\ContainerInterface;
use Table\DataType\Table;

class TableFactory implements AbstractFactoryInterface
{
    public function canCreate(ContainerInterface $services, $requestedName)
    {
        if (!preg_match('/^table:([a-z0-9_-]+)$/', $requestedName, $matches)) {
            return false;
        }
        // Match by exact slug, or by base slug among siblings.
        return Table::tableForBase($services->get('Omeka\ApiManager'), $matches[1]) !== null;
    }

    public function __invoke(ContainerInterface $services, $requestedName, ?array $options = null)
    {
        $base = substr($requestedName, strrpos($requestedName, ':') + 1);
        return new Table($base, $services->get('Omeka\ApiManager'));
    }
}
