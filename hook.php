<?php

use GlpiPlugin\Mailmanager\MailAccount;
use GlpiPlugin\Mailmanager\MailCredential;
use GlpiPlugin\Mailmanager\MailServer;
use GlpiPlugin\Mailmanager\MailObject;
use GlpiPlugin\Mailmanager\MailServerDomain;
use GlpiPlugin\Mailmanager\MailServerProtocol;
use GlpiPlugin\Mailmanager\MailObjectRelation;
use GlpiPlugin\Mailmanager\Right;
use GlpiPlugin\Mailmanager\Config;

function plugin_mailmanager_install(): bool
{
    global $DB;

    $default_charset   = \DBConnection::getDefaultCharset();
    $default_collation = \DBConnection::getDefaultCollation();

    // ----------------------------------------------------------------
    // Table des serveurs mail
    // ----------------------------------------------------------------
    $table = MailServer::getTable();
    if (!$DB->tableExists($table)) {
        $DB->doQuery("
            CREATE TABLE `$table` (
                `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `name`              VARCHAR(255) NOT NULL DEFAULT '',
                `comment`           TEXT,
                `server_type`       VARCHAR(50)  NOT NULL DEFAULT 'standard',
                `links_id_webmail`  INT UNSIGNED NOT NULL DEFAULT 0,
                `manuallinks_id_webmail` INT UNSIGNED NOT NULL DEFAULT 0,
                `fqdn`              VARCHAR(255) NOT NULL DEFAULT '',
                `port`              SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                `encryption`        VARCHAR(20)  NOT NULL DEFAULT 'none',
                `password_in_out`   TINYINT(1)   NOT NULL DEFAULT 0,
                `is_active`         TINYINT(1)   NOT NULL DEFAULT 1,
                `states_id`         INT UNSIGNED NOT NULL DEFAULT 0,
                `entities_id`       INT UNSIGNED NOT NULL DEFAULT 0,
                `is_recursive`      TINYINT(1)   NOT NULL DEFAULT 0,
                `groups_id`         INT UNSIGNED NOT NULL DEFAULT 0,
                `groups_id_tech`    INT UNSIGNED NOT NULL DEFAULT 0,
                `users_id_tech`     INT UNSIGNED NOT NULL DEFAULT 0,
                `plugin_accounts_accounts_id` INT UNSIGNED NOT NULL DEFAULT 0,
                `date_creation`     DATETIME DEFAULT NULL,
                `date_mod`          DATETIME DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `name` (`name`),
                KEY `entities_id` (`entities_id`),
                KEY `is_active` (`is_active`),
                KEY `states_id` (`states_id`),
                KEY `server_type` (`server_type`)
            ) ENGINE=InnoDB
            DEFAULT CHARSET={$default_charset}
            COLLATE={$default_collation}
        ");
    }

    // Migration 0.2.0 : contact technique du serveur (utilisateur GLPI)
    if ($DB->tableExists($table) && !$DB->fieldExists($table, 'users_id_tech')) {
        $DB->doQuery("ALTER TABLE `$table` ADD `users_id_tech` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `groups_id_tech`, ADD KEY `users_id_tech` (`users_id_tech`)");
    }

    // ----------------------------------------------------------------
    // Table de liaison Serveur <-> Domaines (N-N)
    // ----------------------------------------------------------------
    $table = MailServerDomain::getTable();
    if (!$DB->tableExists($table)) {
        $DB->doQuery("
            CREATE TABLE `$table` (
                `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `mailservers_id`  INT UNSIGNED NOT NULL,
                `domains_id`      INT UNSIGNED NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_server_domain` (`mailservers_id`, `domains_id`),
                KEY `domains_id` (`domains_id`)
            ) ENGINE=InnoDB
            DEFAULT CHARSET={$default_charset}
            COLLATE={$default_collation}
        ");
    }

    // ----------------------------------------------------------------
    // Table des protocoles d'un serveur (paramètres propres à chaque protocole)
    // ----------------------------------------------------------------
    $table = MailServerProtocol::getTable();
    if (!$DB->tableExists($table)) {
        $DB->doQuery("
            CREATE TABLE `$table` (
                `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `mailservers_id` INT UNSIGNED NOT NULL,
                `protocol`       VARCHAR(20) NOT NULL DEFAULT '',
                `encryption`     VARCHAR(20) NOT NULL DEFAULT 'ssl_tls',
                `port`           INT UNSIGNED NOT NULL DEFAULT 0,
                `is_active`      TINYINT NOT NULL DEFAULT 1,
                `spa`            TINYINT NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_server_protocol` (`mailservers_id`, `protocol`)
            ) ENGINE=InnoDB
            DEFAULT CHARSET={$default_charset}
            COLLATE={$default_collation}
        ");
    }

    // Migration 0.3.2 : lien « Webmail » du serveur (lien externe)
    $srvT = MailServer::getTable();
    if ($DB->tableExists($srvT) && !$DB->fieldExists($srvT, 'links_id_webmail')) {
        $DB->doQuery("ALTER TABLE `$srvT` ADD `links_id_webmail` INT UNSIGNED NOT NULL DEFAULT 0");
    }

    // Migration 0.3.10 : le Webmail peut aussi être un lien local (ManualLink)
    if ($DB->tableExists($srvT) && !$DB->fieldExists($srvT, 'manuallinks_id_webmail')) {
        $DB->doQuery("ALTER TABLE `$srvT` ADD `manuallinks_id_webmail` INT UNSIGNED NOT NULL DEFAULT 0");
    }

    // Migration 0.3.1 : colonne SPA des protocoles, types de serveur réduits à standard/exchange/ms365
    if ($DB->tableExists($table) && !$DB->fieldExists($table, 'spa')) {
        $DB->doQuery("ALTER TABLE `$table` ADD `spa` TINYINT NOT NULL DEFAULT 0 AFTER `is_active`");
    }
    $srvTable = MailServer::getTable();
    if ($DB->tableExists($srvTable) && $DB->fieldExists($srvTable, 'server_type')) {
        $DB->doQuery("UPDATE `$srvTable` SET `server_type` = 'standard' WHERE `server_type` NOT IN ('exchange', 'ms365')");
        $DB->doQuery("ALTER TABLE `$srvTable` ALTER `server_type` SET DEFAULT 'standard'");
    }

    // ----------------------------------------------------------------
    // Table des objets mail (boîtes, alias, listes, boîtes partagées…)
    // ----------------------------------------------------------------
    $table = MailObject::getTable();
    if (!$DB->tableExists($table)) {
        $DB->doQuery("
            CREATE TABLE `$table` (
                `id`                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `mail_type`             VARCHAR(30)  NOT NULL DEFAULT 'mailbox',
                `email`                 VARCHAR(255) NOT NULL DEFAULT '',
                `domains_id`            INT UNSIGNED NOT NULL DEFAULT 0,
                `is_active`             TINYINT(1)   NOT NULL DEFAULT 1,
                `states_id`             INT UNSIGNED NOT NULL DEFAULT 0,
                `entities_id`           INT UNSIGNED NOT NULL DEFAULT 0,
                `is_recursive`          TINYINT(1)   NOT NULL DEFAULT 0,
                `comment`               TEXT,

                -- Boîte mail
                `users_id`              INT UNSIGNED NOT NULL DEFAULT 0,
                `display_name`          VARCHAR(255) NOT NULL DEFAULT '',
                `plugin_accounts_accounts_id_in`  INT UNSIGNED NOT NULL DEFAULT 0,
                `mailservers_id_in`     INT UNSIGNED NOT NULL DEFAULT 0,
                `mailservers_id_out`    INT UNSIGNED NOT NULL DEFAULT 0,
                `plugin_accounts_accounts_id_out` INT UNSIGNED NOT NULL DEFAULT 0,
                `rescue_email`          VARCHAR(255) NOT NULL DEFAULT '',
                `has_forward`           TINYINT(1)   NOT NULL DEFAULT 0,
                `forward_to`            VARCHAR(255) NOT NULL DEFAULT '',
                `has_autoreply`         TINYINT(1)   NOT NULL DEFAULT 0,
                `softwarelicenses_id`   INT UNSIGNED NOT NULL DEFAULT 0,
                `job_title`             VARCHAR(255) NOT NULL DEFAULT '',
                `department`            VARCHAR(255) NOT NULL DEFAULT '',
                `phone`                 VARCHAR(50)  NOT NULL DEFAULT '',
                `phone_mobile`          VARCHAR(50)  NOT NULL DEFAULT '',
                `postal_code`           VARCHAR(20)  NOT NULL DEFAULT '',
                `city`                  VARCHAR(255) NOT NULL DEFAULT '',
                `country`               VARCHAR(255) NOT NULL DEFAULT '',

                -- Alias
                `alias_target_id`       INT UNSIGNED NOT NULL DEFAULT 0,

                -- Boîte partagée
                `shared_name`           VARCHAR(255) NOT NULL DEFAULT '',
                `shared_has_forward`    TINYINT(1)   NOT NULL DEFAULT 0,
                `shared_forward_to`     VARCHAR(255) NOT NULL DEFAULT '',
                `shared_has_autoreply`  TINYINT(1)   NOT NULL DEFAULT 0,

                `date_creation`         DATETIME DEFAULT NULL,
                `date_mod`              DATETIME DEFAULT NULL,

                PRIMARY KEY (`id`),
                KEY `mail_type` (`mail_type`),
                KEY `email` (`email`),
                KEY `entities_id` (`entities_id`),
                KEY `users_id` (`users_id`),
                KEY `domains_id` (`domains_id`),
                KEY `states_id` (`states_id`)
            ) ENGINE=InnoDB
            DEFAULT CHARSET={$default_charset}
            COLLATE={$default_collation}
        ");
    }

    // ----------------------------------------------------------------
    // Table des relations N-N génériques entre objets mail
    // (liste↔membres, liste↔admins, boîte partagée↔membres, etc.)
    // ----------------------------------------------------------------
    $table = MailObjectRelation::getTable();
    if (!$DB->tableExists($table)) {
        $DB->doQuery("
            CREATE TABLE `$table` (
                `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `mailobjects_id`    INT UNSIGNED NOT NULL,
                `related_id`        INT UNSIGNED NOT NULL,
                `relation_type`     VARCHAR(50)  NOT NULL DEFAULT '',
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_relation` (`mailobjects_id`, `related_id`, `relation_type`),
                KEY `related_id` (`related_id`),
                KEY `relation_type` (`relation_type`)
            ) ENGINE=InnoDB
            DEFAULT CHARSET={$default_charset}
            COLLATE={$default_collation}
        ");
    }

    // ----------------------------------------------------------------
    // Table de configuration du plugin
    // ----------------------------------------------------------------
    $table = Config::getTable();
    if (!$DB->tableExists($table)) {
        $DB->doQuery("
            CREATE TABLE `$table` (
                `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `config_key`   VARCHAR(100) NOT NULL DEFAULT '',
                `config_value` TEXT,
                PRIMARY KEY (`id`),
                UNIQUE KEY `config_key` (`config_key`)
            ) ENGINE=InnoDB
            DEFAULT CHARSET={$default_charset}
            COLLATE={$default_collation}
        ");
    }

    // Clé de chiffrement des identifiants des hébergeurs (générée une seule fois)
    Config::getEncryptionKey();

    // ----------------------------------------------------------------
    // Hébergeurs mail (comptes API) et leurs identifiants chiffrés
    // ----------------------------------------------------------------
    $table = MailAccount::getTable();
    if (!$DB->tableExists($table)) {
        $DB->doQuery("
            CREATE TABLE `$table` (
                `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `name`              VARCHAR(255) NOT NULL DEFAULT '',
                `comment`           TEXT,
                `provider_type`     VARCHAR(50)  NOT NULL DEFAULT '',
                `endpoint`          VARCHAR(100) NOT NULL DEFAULT '',
                `provider_key_name` VARCHAR(255) NOT NULL DEFAULT '',
                `suppliers_id`      INT UNSIGNED NOT NULL DEFAULT 0,
                `groups_id`         INT UNSIGNED NOT NULL DEFAULT 0,
                `groups_id_tech`    INT UNSIGNED NOT NULL DEFAULT 0,
                `is_active`         TINYINT(1)   NOT NULL DEFAULT 1,
                `last_sync_at`      DATETIME DEFAULT NULL,
                `entities_id`       INT UNSIGNED NOT NULL DEFAULT 0,
                `is_recursive`      TINYINT(1)   NOT NULL DEFAULT 0,
                `date_creation`     DATETIME DEFAULT NULL,
                `date_mod`          DATETIME DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `name` (`name`),
                KEY `entities_id` (`entities_id`),
                KEY `provider_type` (`provider_type`),
                KEY `is_active` (`is_active`)
            ) ENGINE=InnoDB
            DEFAULT CHARSET={$default_charset}
            COLLATE={$default_collation}
        ");
    }
    // Migration 0.5.0 : rattachement des serveurs / boîtes à leur hébergeur (synchronisation)
    $srvT0 = MailServer::getTable();
    if ($DB->tableExists($srvT0) && !$DB->fieldExists($srvT0, 'mailaccounts_id')) {
        $DB->doQuery("ALTER TABLE `$srvT0` ADD `mailaccounts_id` INT UNSIGNED NOT NULL DEFAULT 0, ADD `provider_ref` VARCHAR(255) NOT NULL DEFAULT '', ADD KEY `mailaccounts_id` (`mailaccounts_id`)");
    }

    // Migration 0.6.0 : détails de serveur issus de l'hébergeur (nom technique, sécurité, capacités, facturation)
    $cols = [
        'tech_name'             => "VARCHAR(255) NOT NULL DEFAULT ''",
        'provider_name'         => "VARCHAR(255) NOT NULL DEFAULT ''",
        'last_sync_at'          => 'DATETIME DEFAULT NULL',
        'provider_raw'          => 'MEDIUMTEXT',
        'sec_last_update'       => 'DATETIME DEFAULT NULL',
        'sec_complexity'        => 'TINYINT(1) NOT NULL DEFAULT 0',
        'sec_min_length'        => 'INT NOT NULL DEFAULT 0',
        'sec_max_length'        => 'INT NOT NULL DEFAULT 0',
        'sec_max_age'           => 'INT NOT NULL DEFAULT 0',
        'sec_min_age'           => 'INT NOT NULL DEFAULT 0',
        'sec_lockout_threshold' => 'INT NOT NULL DEFAULT 0',
        'sec_lockout_duration'  => 'INT NOT NULL DEFAULT 0',
        'cap_offer'             => "VARCHAR(100) NOT NULL DEFAULT ''",
        'cap_mailbox_max'       => 'INT NOT NULL DEFAULT 0',
        'cap_mailbox_used'      => 'INT NOT NULL DEFAULT 0',
        'cap_redirect_max'      => 'INT NOT NULL DEFAULT 0',
        'cap_redirect_used'     => 'INT NOT NULL DEFAULT 0',
        'cap_mailinglist_max'   => 'INT NOT NULL DEFAULT 0',
        'cap_mailinglist_used'  => 'INT NOT NULL DEFAULT 0',
        'cap_responder_max'     => 'INT NOT NULL DEFAULT 0',
        'cap_responder_used'    => 'INT NOT NULL DEFAULT 0',
        'bill_reference'        => "VARCHAR(255) NOT NULL DEFAULT ''",
        'bill_quantity'         => 'INT NOT NULL DEFAULT 1',
        'bill_renewal_date'     => 'DATE DEFAULT NULL',
        'bill_renewal_months'   => 'INT NOT NULL DEFAULT 12',
        'bill_notice_months'    => 'INT NOT NULL DEFAULT 1',
        'provider_state'        => "VARCHAR(50) NOT NULL DEFAULT ''",
        'provider_iam_state'    => "VARCHAR(50) NOT NULL DEFAULT ''",
        'spam_check_dkim'       => 'TINYINT(1) NOT NULL DEFAULT 0',
        'spam_check_spf'        => 'TINYINT(1) NOT NULL DEFAULT 0',
        'spam_delete_spam'      => 'TINYINT(1) NOT NULL DEFAULT 0',
        'spam_delete_virus'     => 'TINYINT(1) NOT NULL DEFAULT 0',
        'spam_put_in_junk'      => 'TINYINT(1) NOT NULL DEFAULT 0',
        'spam_tag_spam'         => 'TINYINT(1) NOT NULL DEFAULT 0',
        'spam_tag_virus'        => 'TINYINT(1) NOT NULL DEFAULT 0',
        'acc_admin_id'          => 'INT UNSIGNED NOT NULL DEFAULT 0',
        'acc_tech_id'           => 'INT UNSIGNED NOT NULL DEFAULT 0',
        'acc_fin_id'            => 'INT UNSIGNED NOT NULL DEFAULT 0',
        'hashes_id'             => 'INT UNSIGNED NOT NULL DEFAULT 0',
    ];
    foreach ($cols as $col => $def) {
        if ($DB->tableExists($srvT0) && !$DB->fieldExists($srvT0, $col)) {
            $DB->doQuery("ALTER TABLE `$srvT0` ADD `$col` $def");
        }
    }
    $accT0 = MailAccount::getTable();
    $accCols = [
        'server_whitelist'        => 'TEXT',
        'renewal_months'          => 'INT NOT NULL DEFAULT 1',
        'renewal_duration_months' => 'INT NOT NULL DEFAULT 12',
        'acc_admin_id'            => 'INT UNSIGNED NOT NULL DEFAULT 0',
        'acc_tech_id'             => 'INT UNSIGNED NOT NULL DEFAULT 0',
        'acc_fin_id'              => 'INT UNSIGNED NOT NULL DEFAULT 0',
        'contact_hashes_id'       => 'INT UNSIGNED NOT NULL DEFAULT 0',
    ];
    foreach ($accCols as $col => $def) {
        if ($DB->tableExists($accT0) && !$DB->fieldExists($accT0, $col)) {
            $DB->doQuery("ALTER TABLE `$accT0` ADD `$col` $def");
        }
    }

    // Migration 0.4.3 : groupes (fiche alignée sur DNS Hébergeurs)
    if ($DB->tableExists($table) && !$DB->fieldExists($table, 'groups_id')) {
        $DB->doQuery("ALTER TABLE `$table` ADD `groups_id` INT UNSIGNED NOT NULL DEFAULT 0, ADD `groups_id_tech` INT UNSIGNED NOT NULL DEFAULT 0");
    }
    $table = MailCredential::getTable();
    if (!$DB->tableExists($table)) {
        $DB->doQuery("
            CREATE TABLE `$table` (
                `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `mailaccounts_id` INT UNSIGNED NOT NULL DEFAULT 0,
                `cred_key`        VARCHAR(100) NOT NULL DEFAULT '',
                `cred_value`      TEXT,
                `date_mod`        DATETIME DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_cred` (`mailaccounts_id`, `cred_key`)
            ) ENGINE=InnoDB
            DEFAULT CHARSET={$default_charset}
            COLLATE={$default_collation}
        ");
    }

    // Droits par défaut
    Right::addDefaultProfileRights();

    return true;
}

function plugin_mailmanager_uninstall(): bool
{
    global $DB;

    $tables = [
        MailObjectRelation::getTable(),
        MailObject::getTable(),
        MailServerDomain::getTable(),
        MailServerProtocol::getTable(),
        MailServer::getTable(),
        MailCredential::getTable(),
        MailAccount::getTable(),
        Config::getTable(),
    ];

    foreach ($tables as $table) {
        if ($DB->tableExists($table)) {
            $DB->doQuery("DROP TABLE `$table`");
        }
    }

    Right::removeProfileRights();

    return true;
}

function plugin_mailmanager_activate(): void
{
    Right::addDefaultProfileRights();
}
