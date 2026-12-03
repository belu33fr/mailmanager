<?php

namespace GlpiPlugin\Mailmanager;

use CommonDBTM;

/**
 * Identifiants API d'un hébergeur mail (clé/valeur), chiffrés en base (AES-256-CBC).
 */
class MailCredential extends CommonDBTM
{
    public static $rightname = Right::RIGHT_MAILACCOUNT;

    public static function getTable($classname = null): string
    {
        return 'glpi_plugin_mailmanager_mailcredentials';
    }

    /** Enregistre (ou remplace) les valeurs non vides ; une valeur vide conserve l'existante. */
    public static function saveForAccount(int $accountId, array $credentials): void
    {
        global $DB;
        foreach ($credentials as $key => $value) {
            if ($value === '' || $value === null) {
                continue;
            }
            $enc      = Config::encrypt((string) $value);
            $now      = date('Y-m-d H:i:s');
            $existing = $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => ['mailaccounts_id' => $accountId, 'cred_key' => $key],
            ])->current();
            if ($existing) {
                $DB->update(self::getTable(), ['cred_value' => $enc, 'date_mod' => $now], ['id' => $existing['id']]);
            } else {
                $DB->insert(self::getTable(), [
                    'mailaccounts_id' => $accountId,
                    'cred_key'        => $key,
                    'cred_value'      => $enc,
                    'date_mod'        => $now,
                ]);
            }
        }
    }

    /** @return array<string,string> identifiants déchiffrés */
    public static function getForAccount(int $accountId): array
    {
        global $DB;
        $out = [];
        foreach ($DB->request(['FROM' => self::getTable(), 'WHERE' => ['mailaccounts_id' => $accountId]]) as $row) {
            $out[$row['cred_key']] = Config::decrypt((string) $row['cred_value']);
        }
        return $out;
    }

    /** Clés renseignées (sans les valeurs) : pour l'affichage « déjà défini ». */
    public static function getDefinedKeys(int $accountId): array
    {
        global $DB;
        $keys = [];
        foreach ($DB->request(['FROM' => self::getTable(), 'WHERE' => ['mailaccounts_id' => $accountId]]) as $row) {
            if ((string) $row['cred_value'] !== '') {
                $keys[] = $row['cred_key'];
            }
        }
        return $keys;
    }

    public static function deleteForAccount(int $accountId): void
    {
        global $DB;
        $DB->delete(self::getTable(), ['mailaccounts_id' => $accountId]);
    }
}
