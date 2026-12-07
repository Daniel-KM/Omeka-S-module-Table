<?php declare(strict_types=1);

namespace Table;

use Common\Stdlib\PsrMessage;

/**
 * @var Module $this
 * @var \Laminas\ServiceManager\ServiceLocatorInterface $services
 * @var string $newVersion
 * @var string $oldVersion
 *
 * @var \Omeka\Api\Manager $api
 * @var \Omeka\Settings\Settings $settings
 * @var \Doctrine\DBAL\Connection $connection
 * @var \Doctrine\ORM\EntityManager $entityManager
 * @var \Omeka\Mvc\Controller\Plugin\Messenger $messenger
 */
$plugins = $services->get('ControllerPluginManager');
$api = $plugins->get('api');
$settings = $services->get('Omeka\Settings');
$translate = $plugins->get('translate');
$connection = $services->get('Omeka\Connection');
$messenger = $plugins->get('messenger');
$entityManager = $services->get('Omeka\EntityManager');

if (!method_exists($this, 'checkModuleActiveVersion') || !$this->checkModuleActiveVersion('Common', '3.4.98')) {
    $message = new \Omeka\Stdlib\Message(
        $translate('The module %1$s should be upgraded to version %2$s or later.'), // @translate
        'Common', '3.4.98'
    );
    $messenger->addError($message);
    throw new \Omeka\Module\Exception\ModuleCannotInstallException((string) $translate('Missing requirement. Unable to upgrade.')); // @translate
}

if (version_compare($oldVersion, '3.4.1', '<')) {
    $sql = <<<'SQL'
        ALTER TABLE `tables`
        CHANGE `title` `title` varchar(190) NOT NULL AFTER `owner_id`,
        ADD`source` TEXT DEFAULT NULL AFTER `title`,
        ADD `comment` TEXT DEFAULT NULL AFTER `source`,
        CHANGE `slug` `slug` varchar(190) NOT NULL AFTER `comment`;
        SQL;
    $connection->executeStatement($sql);
}

if (version_compare($oldVersion, '3.4.3', '<')) {
    $sql = <<<'SQL'
        ALTER TABLE `tables`
        DROP INDEX `idx_table_slug`;
        SQL;
    try {
        $connection->executeStatement($sql);
    } catch (\Throwable $e) {
        // No index.
    }

    $sql = <<<'SQL'
        ALTER TABLE `tables`
        CHANGE `slug` `slug` varchar(190) NOT NULL AFTER `owner_id`,
        ADD `is_associative` tinyint(1) NOT NULL DEFAULT 0 AFTER `slug`,
        CHANGE `title` `title` varchar(190) NOT NULL AFTER `is_associative`,
        CHANGE `lang` `lang` varchar(190) DEFAULT NULL AFTER `title`,
        CHANGE `source` `source` text DEFAULT NULL AFTER `lang`,
        CHANGE `comment` `comment` text DEFAULT NULL AFTER `source`;
        SQL;
    $connection->executeStatement($sql);

    $sql = <<<'SQL'
        UPDATE `tables`
        SET `is_associative` = 1;
        SQL;
    $connection->executeStatement($sql);

    $sql = <<<'SQL'
        ALTER TABLE `table_code`
        ADD `lang` varchar(190) DEFAULT NULL AFTER `label`;
        SQL;
    $connection->executeStatement($sql);

    $message = new PsrMessage(
        'It is now possible to create table with multiple labels for one code.' // @translate
    );
    $messenger->addSuccess($message);

    $message = new PsrMessage(
        'It is now possible to set a language to labels. When set, all labels should have a different language.' // @translate
    );
    $messenger->addSuccess($message);

    $message = new PsrMessage(
        'The api output did not change for associative tables, but is different for tables with multiple labels. Check your code if needed.' // @translate
    );
    $messenger->addWarning($message);
}

if (version_compare($oldVersion, '3.4.8', '<')) {
    $sql = <<<'SQL'
        ALTER TABLE `table_code`
        DROP INDEX `idx_table_label`;
        SQL;
    try {
        $connection->executeStatement($sql);
    } catch (\Throwable $e) {
        // No index.
    }

    $sql = <<<'SQL'
        ALTER TABLE `table_code`
        DROP COLUMN `lang`;
        SQL;
    try {
        $connection->executeStatement($sql);
    } catch (\Throwable $e) {
        // No column.
    }

    $message = new PsrMessage(
        'The language is no longer set on each code: use the language of the table instead.' // @translate
    );
    $messenger->addWarning($message);
}

if (version_compare($oldVersion, '3.4.9', '<')) {
    $sql = <<<'SQL'
        ALTER TABLE `tables`
        ADD `is_public` tinyint(1) NOT NULL DEFAULT 1 AFTER `is_associative`;
        SQL;
    try {
        $connection->executeStatement($sql);
    } catch (\Throwable $e) {
        // Column already exists.
    }

    $message = new PsrMessage(
        'Tables have a visibility flag: existing tables are public by default.' // @translate
    );
    $messenger->addSuccess($message);

    $message = new PsrMessage(
        'Tables are now data types and can be used as property values. Update your resource templates to use them. The code is stored and displayed as label with the locale of the site.' // @translate
    );
    $messenger->addSuccess($message);
}

if (version_compare($oldVersion, '3.4.10', '<')) {
    // Each statement is executed separately: a multi-statement query is not
    // portable and fails when the emulation of prepares is disabled.
    $sqls = [
        'ALTER TABLE `tables` ADD `is_tree` tinyint(1) NOT NULL DEFAULT 0 AFTER `is_associative`;',
        'ALTER TABLE `table_code` ADD `parent_id` int DEFAULT NULL AFTER `table_id`;',
        'ALTER TABLE `table_code` ADD `position` int DEFAULT NULL AFTER `label`;',
        'ALTER TABLE `table_code` ADD INDEX IDX_3DC37053727ACA70 (`parent_id`);',
        'ALTER TABLE `table_code` ADD INDEX idx_table_parent (`table_id`, `parent_id`);',
        'ALTER TABLE `table_code` ADD CONSTRAINT FK_3DC37053727ACA70 FOREIGN KEY (`parent_id`) REFERENCES `table_code` (`id`) ON DELETE CASCADE;',
    ];
    foreach ($sqls as $sql) {
        try {
            $connection->executeStatement($sql);
        } catch (\Throwable $e) {
            // Column, index or constraint already exists.
        }
    }

    $message = new PsrMessage(
        'A table can be a tree: set the option on the table, then define the parent of each code. Existing tables are unchanged and remain flat.' // @translate
    );
    $messenger->addSuccess($message);
}
