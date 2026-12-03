<?php

namespace GlpiPlugin\Mailmanager;

/**
 * Protocoles pris en charge par un serveur mail, avec leurs paramètres propres
 * (chiffrement, port, actif). Un serveur a 0..n protocoles, un seul par type.
 */
class MailServerProtocol
{
    public const TABLE = 'glpi_plugin_mailmanager_mailserverprotocols';

    /** Catalogue : libellé, chiffrements permis, port par défaut selon le chiffrement. */
    public const CATALOG = [
        'imap'       => ['label' => 'IMAP',       'spa' => true, 'ports' => ['ssl_tls' => 993, 'starttls' => 143, 'none' => 143]],
        'pop3'       => ['label' => 'POP3',       'ports' => ['ssl_tls' => 995, 'starttls' => 110, 'none' => 110]],
        'smtp'       => ['label' => 'SMTP',       'spa' => true, 'ports' => ['ssl_tls' => 465, 'starttls' => 587, 'none' => 25]],
        'activesync' => ['label' => 'ActiveSync', 'ports' => ['ssl_tls' => 443]],
        'mapi'       => ['label' => 'MAPI',       'ports' => ['ssl_tls' => 443]],
        'graph'      => ['label' => 'Microsoft Graph', 'ports' => ['ssl_tls' => 443]],
    ];

    /** Protocoles proposés pour tout type de serveur. */
    public const BASE = ['imap', 'pop3', 'smtp'];

    /** Protocoles supplémentaires selon le type de serveur. */
    public const EXTRA_BY_SERVER_TYPE = [
        'exchange' => ['activesync', 'mapi'],
        'ms365'    => ['graph'],
    ];

    /** Protocoles permis pour un type de serveur. */
    public static function allowedFor(string $serverType): array
    {
        return array_merge(self::BASE, self::EXTRA_BY_SERVER_TYPE[$serverType] ?? []);
    }

    public static function getTable(): string
    {
        return self::TABLE;
    }

    /** Données pour l'interface (catalogue complet, libellés de chiffrement, protocoles par type). */
    public static function getUiData(array $current): array
    {
        $encLabels = [];
        foreach (['none', 'ssl_tls', 'starttls'] as $enc) {
            $encLabels[$enc] = MailServer::ENCRYPTIONS[$enc] ?? $enc;
        }
        return [
            'catalog'    => self::CATALOG,
            'encLabels'  => $encLabels,
            'base'       => self::BASE,
            'extra'      => self::EXTRA_BY_SERVER_TYPE,
            'current'    => $current,
        ];
    }

    public static function getForServer(int $serverId): array
    {
        global $DB;
        $rows = [];
        foreach ($DB->request([
            'FROM'  => self::TABLE,
            'WHERE' => ['mailservers_id' => $serverId],
            'ORDER' => 'id ASC',
        ]) as $r) {
            $rows[] = [
                'protocol'   => $r['protocol'],
                'encryption' => $r['encryption'],
                'port'       => (int) $r['port'],
                'is_active'  => (int) $r['is_active'],
                'spa'        => (int) $r['spa'],
            ];
        }
        return $rows;
    }

    /** Remplace la liste des protocoles du serveur par celle fournie (validée). */
    public static function syncForServer(int $serverId, array $rows, ?string $serverType = null): void
    {
        global $DB;
        $allowed = $serverType !== null ? self::allowedFor($serverType) : array_keys(self::CATALOG);

        $clean = [];
        foreach ($rows as $r) {
            $proto = (string) ($r['protocol'] ?? '');
            if (!isset(self::CATALOG[$proto]) || isset($clean[$proto]) || !in_array($proto, $allowed, true)) {
                continue;
            }
            $enc = (string) ($r['encryption'] ?? 'ssl_tls');
            if (!isset(self::CATALOG[$proto]['ports'][$enc])) {
                $enc = array_key_first(self::CATALOG[$proto]['ports']);
            }
            $port = (int) ($r['port'] ?? 0);
            if ($port < 1 || $port > 65535) {
                $port = self::CATALOG[$proto]['ports'][$enc];
            }
            $clean[$proto] = [
                'protocol'   => $proto,
                'encryption' => $enc,
                'port'       => $port,
                'is_active'  => empty($r['is_active']) ? 0 : 1,
                'spa'        => (!empty($r['spa']) && !empty(self::CATALOG[$proto]['spa'])) ? 1 : 0,
            ];
        }

        $existing = [];
        foreach ($DB->request(['FROM' => self::TABLE, 'WHERE' => ['mailservers_id' => $serverId]]) as $r) {
            $existing[$r['protocol']] = (int) $r['id'];
        }

        foreach ($existing as $proto => $id) {
            if (!isset($clean[$proto])) {
                $DB->delete(self::TABLE, ['id' => $id]);
            }
        }
        foreach ($clean as $proto => $data) {
            if (isset($existing[$proto])) {
                $DB->update(self::TABLE, $data, ['id' => $existing[$proto]]);
            } else {
                $DB->insert(self::TABLE, ['mailservers_id' => $serverId] + $data);
            }
        }
    }

    /** Supprime les protocoles non permis par le type de serveur. */
    public static function pruneForType(int $serverId, string $serverType): void
    {
        global $DB;
        foreach ($DB->request(['FROM' => self::TABLE, 'WHERE' => ['mailservers_id' => $serverId]]) as $r) {
            if (!in_array($r['protocol'], self::allowedFor($serverType), true)) {
                $DB->delete(self::TABLE, ['id' => $r['id']]);
            }
        }
    }

    public static function deleteAllForServer(int $serverId): void
    {
        global $DB;
        $DB->delete(self::TABLE, ['mailservers_id' => $serverId]);
    }
}
