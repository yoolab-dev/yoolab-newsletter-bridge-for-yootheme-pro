CREATE TABLE IF NOT EXISTS `#__newsletterbridge_forms` (
    `form` varchar(64) NOT NULL COMMENT 'Form plugin and form id, "convertforms:3"',
    `settings` text NOT NULL COMMENT 'JSON: which consent subscribes to which list',
    PRIMARY KEY (`form`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
