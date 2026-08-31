CREATE TABLE `tables` (
    `id` INT AUTO_INCREMENT NOT NULL,
    `owner_id` INT DEFAULT NULL,
    `slug` VARCHAR(190) NOT NULL,
    `is_associative` TINYINT(1) NOT NULL DEFAULT 0,
    `is_tree` TINYINT(1) NOT NULL DEFAULT 0,
    `is_public` TINYINT(1) NOT NULL DEFAULT 1,
    `title` VARCHAR(190) NOT NULL,
    `lang` VARCHAR(190) DEFAULT NULL,
    `source` TEXT DEFAULT NULL,
    `comment` TEXT DEFAULT NULL,
    `created` DATETIME NOT NULL,
    `modified` DATETIME DEFAULT NULL,
    UNIQUE INDEX UNIQ_84470221989D9B62 (`slug`),
    INDEX IDX_844702217E3C61F9 (`owner_id`),
    PRIMARY KEY(`id`)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB;
CREATE TABLE `table_code` (
    `id` INT AUTO_INCREMENT NOT NULL,
    `table_id` INT NOT NULL,
    `parent_id` INT DEFAULT NULL,
    `code` VARCHAR(190) NOT NULL,
    `label` LONGTEXT NOT NULL,
    `position` INT DEFAULT NULL,
    INDEX IDX_3DC37053ECFF285C (`table_id`),
    INDEX IDX_3DC37053727ACA70 (`parent_id`),
    INDEX idx_table_code (`table_id`, `code`),
    INDEX idx_table_parent (`table_id`, `parent_id`),
    PRIMARY KEY(`id`)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB;
ALTER TABLE `tables` ADD CONSTRAINT FK_844702217E3C61F9 FOREIGN KEY (`owner_id`) REFERENCES `user` (`id`) ON DELETE SET NULL;
ALTER TABLE `table_code` ADD CONSTRAINT FK_3DC37053ECFF285C FOREIGN KEY (`table_id`) REFERENCES `tables` (`id`) ON DELETE CASCADE;
ALTER TABLE `table_code` ADD CONSTRAINT FK_3DC37053727ACA70 FOREIGN KEY (`parent_id`) REFERENCES `table_code` (`id`) ON DELETE CASCADE;
