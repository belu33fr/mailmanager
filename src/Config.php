<?php

namespace GlpiPlugin\Mailmanager;

use CommonDBTM;

class Config extends CommonDBTM
{
    public static $rightname = 'config';

    public static function getTypeName($nb = 0): string
    {
        return __('Configuration Mail Manager', 'mailmanager');
    }

    public static function getTable($classname = null): string
    {
        return 'glpi_plugin_mailmanager_configs';
    }

    public static function getConfig(string $key, $default = null)
    {
        global $DB;
        $row = $DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => ['config_key' => $key],
        ])->current();
        return $row ? $row['config_value'] : $default;
    }

    // ------------------------------------------------------------------
    // Chiffrement AES-256-CBC des identifiants des hébergeurs
    // ------------------------------------------------------------------

    private static ?string $encryptionKey = null;

    /** Clé (hex) stockée dans la table de configuration ; générée au besoin. */
    public static function getEncryptionKey(): string
    {
        global $DB;
        if (self::$encryptionKey === null) {
            $row = $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => ['config_key' => 'encryption_key'],
            ])->current();
            if (!$row || ($row['config_value'] ?? '') === '') {
                $key = bin2hex(random_bytes(32));
                if ($row) {
                    $DB->update(self::getTable(), ['config_value' => $key], ['id' => $row['id']]);
                } else {
                    $DB->insert(self::getTable(), ['config_key' => 'encryption_key', 'config_value' => $key]);
                }
                self::$encryptionKey = $key;
            } else {
                self::$encryptionKey = (string) $row['config_value'];
            }
        }
        return self::$encryptionKey;
    }

    public static function encrypt(string $value): string
    {
        if ($value === '') {
            return '';
        }
        $key    = hex2bin(self::getEncryptionKey());
        $iv     = random_bytes(16);
        $cipher = openssl_encrypt($value, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
        if ($cipher === false) {
            throw new \RuntimeException('Erreur de chiffrement.');
        }
        return base64_encode($iv . $cipher);
    }

    public static function decrypt(string $encrypted): string
    {
        if ($encrypted === '') {
            return '';
        }
        $key = hex2bin(self::getEncryptionKey());
        $raw = base64_decode($encrypted, true);
        if ($raw === false || strlen($raw) < 17) {
            return '';
        }
        $plain = openssl_decrypt(substr($raw, 16), 'AES-256-CBC', $key, OPENSSL_RAW_DATA, substr($raw, 0, 16));
        return $plain !== false ? $plain : '';
    }

    /** Types de compte du plugin Accounts (noms), pour les listes déroulantes de la configuration. */
    public static function getAccountTypeNames(): array
    {
        global $DB;
        if (!$DB->tableExists('glpi_plugin_accounts_accounttypes')) {
            return [];
        }
        $names = [];
        foreach ($DB->request(['SELECT' => ['name'], 'FROM' => 'glpi_plugin_accounts_accounttypes', 'ORDER' => 'name']) as $r) {
            $names[] = (string) $r['name'];
        }
        return $names;
    }

    /** Nom du type de compte « Hébergeurs et Serveurs » (comptes administrateur, technicien, financier). */
    public static function getSupplierAccountType(): string
    {
        $v = trim((string) self::getConfig('supplier_account_type', 'Fournisseur'));
        return $v !== '' ? $v : 'Fournisseur';
    }

    /** ID du type de compte « Hébergeurs et Serveurs » (0 si introuvable). */
    public static function getSupplierAccountTypeId(): int
    {
        global $DB;
        if (!$DB->tableExists('glpi_plugin_accounts_accounttypes')) {
            return 0;
        }
        $row = $DB->request(['FROM' => 'glpi_plugin_accounts_accounttypes', 'WHERE' => ['name' => self::getSupplierAccountType()]])->current();
        return $row ? (int) $row['id'] : 0;
    }

    public function display($options = []): void
    {
        $canedit = \Session::haveRight(Right::RIGHT_CONFIG, UPDATE);

        \Glpi\Application\View\TemplateRenderer::getInstance()->display(
            '@mailmanager/config.html.twig',
            [
                'canedit'              => $canedit,
                'default_server_type'  => self::getConfig('default_server_type', 'imap'),
                'accounts_plugin_type' => self::getConfig('accounts_plugin_type', 'mail'),
                'supplier_account_type' => self::getSupplierAccountType(),
                'account_types'        => self::getAccountTypeNames(),
                'config_url'           => \Plugin::getWebDir('mailmanager') . '/front/config.php',
            ]
        );
    }

    public static function save(array $input): void
    {
        global $DB;
        $allowed = ['default_server_type', 'accounts_plugin_type', 'supplier_account_type'];
        foreach ($allowed as $key) {
            if (!isset($input[$key])) continue;
            $existing = $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => ['config_key' => $key],
            ])->current();
            if ($existing) {
                $DB->update(self::getTable(), ['config_value' => $input[$key]], ['id' => $existing['id']]);
            } else {
                $DB->insert(self::getTable(), ['config_key' => $key, 'config_value' => $input[$key]]);
            }
        }
        \Session::addMessageAfterRedirect(__('Configuration enregistrée.', 'mailmanager'), true, INFO);
    }
}
