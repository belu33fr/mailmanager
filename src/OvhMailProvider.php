<?php

namespace GlpiPlugin\Mailmanager;

/**
 * Hébergeur OVH / OVHcloud — lecture seule (GET uniquement).
 * Produits mail couverts : MX Plan (/email/domain), Email Pro (/email/pro),
 * Exchange hébergé (/email/exchange).
 */
class OvhMailProvider implements MailProviderInterface
{
    private const OVH_ENDPOINTS = [
        'ovh-eu'        => 'https://eu.api.ovh.com/1.0',
        'ovh-ca'        => 'https://ca.api.ovh.com/1.0',
        'ovh-us'        => 'https://api.us.ovhcloud.com/1.0',
        'soyoustart-eu' => 'https://eu.api.soyoustart.com/1.0',
        'soyoustart-ca' => 'https://ca.api.soyoustart.com/1.0',
        'kimsufi-eu'    => 'https://eu.api.kimsufi.com/1.0',
        'kimsufi-ca'    => 'https://ca.api.kimsufi.com/1.0',
    ];

    private string $endpoint;
    private string $appKey;
    private string $appSecret;
    private string $consumerKey;
    private ?int   $timeDelta = null;

    public function __construct(array $credentials, string $endpoint = 'ovh-eu')
    {
        $this->appKey      = (string) ($credentials['app_key'] ?? '');
        $this->appSecret   = (string) ($credentials['app_secret'] ?? '');
        $this->consumerKey = (string) ($credentials['consumer_key'] ?? '');
        $this->endpoint    = self::OVH_ENDPOINTS[$endpoint] ?? self::OVH_ENDPOINTS['ovh-eu'];
    }

    public static function getLabel(): string
    {
        return 'OVH / OVHcloud';
    }

    public static function getEndpoints(): array
    {
        return [
            'ovh-eu'        => 'OVH Europe (ovh-eu)',
            'ovh-ca'        => 'OVH Canada (ovh-ca)',
            'ovh-us'        => 'OVHcloud US (ovh-us)',
            'soyoustart-eu' => 'So you Start Europe',
            'soyoustart-ca' => 'So you Start Canada',
            'kimsufi-eu'    => 'Kimsufi Europe',
            'kimsufi-ca'    => 'Kimsufi Canada',
        ];
    }

    public static function getCredentialFields(): array
    {
        return [
            ['key' => 'app_key',      'label' => 'Application Key (AK)',    'type' => 'text',     'required' => true, 'help' => 'Créer sur https://eu.api.ovh.com/createApp'],
            ['key' => 'app_secret',   'label' => 'Application Secret (AS)', 'type' => 'password', 'required' => true, 'help' => 'Fourni lors de la création'],
            ['key' => 'consumer_key', 'label' => 'Consumer Key (CK)',       'type' => 'password', 'required' => true, 'help' => 'Droits GET demandés : /email/domain*, /email/pro*, /email/exchange*'],
        ];
    }

    /**
     * Valide la clé sans exiger de droit sur /me : /auth/currentCredential est accessible
     * à toute Consumer Key valide (les droits demandés sont /email/*, pas /me).
     */
    public function testConnection(): bool
    {
        $cred = $this->get('/auth/currentCredential');
        if (!is_array($cred) || !isset($cred['status'])) {
            throw new \RuntimeException('Réponse inattendue de l\'API OVH.');
        }
        if ($cred['status'] !== 'validated') {
            throw new \RuntimeException('Consumer Key non validée (statut : ' . $cred['status'] . '). Validez-la sur la page d\'autorisation OVH.');
        }
        if (!empty($cred['expiration']) && strtotime((string) $cred['expiration']) < time()) {
            throw new \RuntimeException('Consumer Key expirée le ' . $cred['expiration'] . '.');
        }
        return true;
    }

    /** Accès aux produits mail avec cette clé : une ligne par produit. */
    public function diagnose(): array
    {
        $lines = [];
        foreach (['/email/mxplan' => 'MX Plan', '/email/domain' => 'Email domaine (MX)', '/email/pro' => 'Email Pro', '/email/exchange' => 'Exchange hébergé'] as $path => $label) {
            try {
                $r = $this->get($path);
                $lines[] = sprintf('%s : %d service(s)', $label, is_array($r) ? count($r) : 0);
            } catch (\RuntimeException $e) {
                $lines[] = $label . ' : ' . (str_contains($e->getMessage(), '[OVH 403]')
                    ? 'accès refusé (la Consumer Key n\'a pas le droit GET sur ' . $path . '*)'
                    : $e->getMessage());
            }
        }
        return $lines;
    }

    public function listServers(): array
    {
        $servers = [];

        // MX Plan (service /email/mxplan)
        foreach ($this->listOrEmpty('/email/mxplan') as $svc) {
            $servers[] = ['ref' => 'mxplan:' . $svc, 'name' => (string) $svc, 'type' => 'standard', 'product' => 'MX Plan'];
        }
        // Messagerie incluse dans un hébergement / domaine (/email/domain) : un « serveur » par domaine
        foreach ($this->listOrEmpty('/email/domain') as $domain) {
            $servers[] = ['ref' => 'maildomain:' . $domain, 'name' => (string) $domain, 'type' => 'standard', 'product' => 'Email domaine (MX)'];
        }
        // Email Pro : un service par offre
        foreach ($this->listOrEmpty('/email/pro') as $svc) {
            $servers[] = ['ref' => 'emailpro:' . $svc, 'name' => (string) $svc, 'type' => 'standard', 'product' => 'Email Pro'];
        }
        // Exchange hébergé : organisation + service
        foreach ($this->listOrEmpty('/email/exchange') as $org) {
            foreach ($this->listOrEmpty('/email/exchange/' . rawurlencode((string) $org) . '/service') as $svc) {
                $servers[] = [
                    'ref'     => 'exchange:' . $org . '/' . $svc,
                    'name'    => (string) $svc,
                    'type'    => 'exchange',
                    'product' => 'Exchange hébergé',
                ];
            }
        }
        return $servers;
    }

    public function listMailboxes(string $serverRef): array
    {
        [$product, $id] = array_pad(explode(':', $serverRef, 2), 2, '');
        $boxes = [];

        if ($product === 'mxplan') {
            foreach ($this->listOrEmpty('/email/mxplan/' . rawurlencode($id) . '/account') as $acc) {
                $mail = is_array($acc) ? (string) ($acc['primaryEmailAddress'] ?? '') : (string) $acc;
                if ($mail !== '') {
                    $boxes[] = ['ref' => $mail, 'email' => $mail];
                }
            }
        } elseif ($product === 'maildomain') {
            foreach ($this->listOrEmpty('/email/domain/' . rawurlencode($id) . '/account') as $acc) {
                $boxes[] = ['ref' => $acc . '@' . $id, 'email' => $acc . '@' . $id];
            }
        } elseif ($product === 'emailpro') {
            foreach ($this->listOrEmpty('/email/pro/' . rawurlencode($id) . '/account') as $mail) {
                $boxes[] = ['ref' => (string) $mail, 'email' => (string) $mail];
            }
        } elseif ($product === 'exchange') {
            [$org, $svc] = array_pad(explode('/', $id, 2), 2, '');
            foreach ($this->listOrEmpty('/email/exchange/' . rawurlencode($org) . '/service/' . rawurlencode($svc) . '/account') as $acc) {
                $mail = is_array($acc) ? (string) ($acc['primaryEmailAddress'] ?? '') : (string) $acc;
                if ($mail !== '') {
                    $boxes[] = ['ref' => $mail, 'email' => $mail];
                }
            }
        }
        return $boxes;
    }

    public function getServerDetails(string $serverRef): array
    {
        [$product, $id] = array_pad(explode(':', $serverRef, 2), 2, '');
        $q = static fn(string $v): string => rawurlencode($v);

        $raw = [];
        $domains = [];
        switch ($product) {
            case 'mxplan':
                $base = '/email/mxplan/' . $q($id);
                $raw['service']     = $this->tryGet($base);
                $raw['server']      = $this->tryGet($base . '/server');
                $raw['serviceInfos'] = $this->tryGet($base . '/serviceInfos');
                $domains            = $this->listOrEmpty($base . '/domain');
                break;
            case 'emailpro':
                $base = '/email/pro/' . $q($id);
                $raw['service']     = $this->tryGet($base);
                $raw['server']      = $this->tryGet($base . '/server');
                $raw['serviceInfos'] = $this->tryGet($base . '/serviceInfos');
                $domains            = $this->listOrEmpty($base . '/domain');
                break;
            case 'exchange':
                [$org, $svc] = array_pad(explode('/', $id, 2), 2, '');
                $base = '/email/exchange/' . $q($org) . '/service/' . $q($svc);
                $raw['service']     = $this->tryGet($base);
                $raw['serviceInfos'] = $this->tryGet('/email/exchange/' . $q($org) . '/serviceInfos');
                $domains            = $this->listOrEmpty($base . '/domain');
                break;
            case 'maildomain':
                $base = '/email/domain/' . $q($id);
                $raw['service']     = $this->tryGet($base);
                $raw['summary']     = $this->tryGet($base . '/summary');
                $raw['serviceInfos'] = $this->tryGet($base . '/serviceInfos');
                $domains            = [$id];
                break;
            default:
                throw new \RuntimeException('Référence serveur inconnue : ' . $serverRef);
        }

        $svc  = is_array($raw['service'] ?? null) ? $raw['service'] : [];
        $flat = [];
        foreach ($raw as $part => $data) {
            if (is_array($data)) {
                self::flatten($data, $part, $flat);
            }
        }

        $domains = array_values(array_filter(array_map('strval', $domains)));
        if (!$domains && !empty($svc['domain'])) {
            $domains = [(string) $svc['domain']];
        }

        $rawState = (string) ($svc['state'] ?? $svc['status'] ?? '');
        $state  = strtolower($rawState);
        $active = $state === '' ? true : in_array($state, ['ok'], true);

        $expiration = (string) ($raw['serviceInfos']['expiration'] ?? '');
        // Adresse du serveur : « hostname » + « domain » de /email/mxplan/{service}
        $host = trim((string) ($svc['hostname'] ?? ''));
        $dom  = trim((string) ($svc['domain'] ?? ''));
        if ($host !== '' && $dom !== '') {
            $fqdn = str_contains($host, '.') ? $host : $host . '.' . $dom;
        } else {
            $fqdn = $host !== '' ? $host : $this->firstString($flat, ['/(^|\.)(fqdn)$/i', '/server.*(name|host)/i']);
        }
        if ($fqdn === '' && !empty($raw['server']['ip'])) {
            $fqdn = (string) $raw['server']['ip'];
        }
        $weburl = trim((string) ($svc['webUrl'] ?? $svc['weburl'] ?? $this->firstString($flat, ['/weburl/i'])));
        $spamCfg = is_array($svc['spamAndVirusConfiguration'] ?? null) ? $svc['spamAndVirusConfiguration'] : [];
        $si = is_array($raw['serviceInfos'] ?? null) ? $raw['serviceInfos'] : [];
        // Les contacts ne sont pas rattachés au service mxplan : on les cherche sur le domaine principal du serveur
        // (/email/domain/{domaine}/serviceInfos, puis /domain/{domaine}/serviceInfos).
        if (empty($si['contactAdmin']) && $dom !== '') {
            foreach (['/email/domain/' . rawurlencode($dom) . '/serviceInfos', '/domain/' . rawurlencode($dom) . '/serviceInfos'] as $path) {
                $di = $this->tryGet($path);
                if (is_array($di) && !empty($di['contactAdmin'])) {
                    $raw['contactsFrom'] = $path;
                    $raw['domainServiceInfos'] = $di;
                    $si = $di;
                    break;
                }
            }
        }

        $num = fn(array $patterns) => $this->firstNumber($flat, $patterns);
        $cap = [
            'mailbox'     => [$num(['/(max|allowed|quota).*(account|mailbox)/i', '/account.*max/i']), $num(['/(configured|current|used|count).*(account|mailbox)/i', '/account.*(configured|current|used|count)/i'])],
            'redirect'    => [$num(['/(max|allowed).*redirect/i', '/redirect.*max/i']), $num(['/(configured|current|used|count).*redirect/i', '/redirect.*(current|used|count)/i'])],
            'mailinglist' => [$num(['/(max|allowed).*mailing/i', '/mailing.*max/i']), $num(['/(configured|current|used|count).*mailing/i', '/mailing.*(current|used|count)/i'])],
            'responder'   => [$num(['/(max|allowed).*responder/i', '/responder.*max/i']), $num(['/(configured|current|used|count).*responder/i', '/responder.*(current|used|count)/i'])],
        ];

        return [
            'tech_name'  => $id,
            'state'      => $rawState,
            'iam_state'  => (string) (is_array($svc['iam'] ?? null) ? ($svc['iam']['state'] ?? '') : ''),
            'weburl'     => $weburl,
            'spam'       => [
                'check_dkim'   => !empty($spamCfg['checkDKIM']),
                'check_spf'    => !empty($spamCfg['checkSPF']),
                'delete_spam'  => !empty($spamCfg['deleteSpam']),
                'delete_virus' => !empty($spamCfg['deleteVirus']),
                'put_in_junk'  => !empty($spamCfg['putInJunk']),
                'tag_spam'     => !empty($spamCfg['tagSpam']),
                'tag_virus'    => !empty($spamCfg['tagVirus']),
            ],
            'contacts'   => [
                'admin'   => (string) ($si['contactAdmin'] ?? ''),
                'tech'    => (string) ($si['contactTech'] ?? ''),
                'billing' => (string) ($si['contactBilling'] ?? ''),
            ],
            'name'       => (string) ($svc['displayName'] ?? $svc['name'] ?? $id),
            'active'     => $active,
            'domains'    => $domains,
            'fqdn'       => $fqdn,
            'offer'      => (string) ($svc['offer'] ?? ''),
            'expiration' => $expiration !== '' ? substr($expiration, 0, 10) : '',
            'security'   => [
                'last_update'       => $this->firstString($flat, ['/lastupdate/i', '/lastmodif/i']),
                'complexity'        => $this->firstBool($flat, ['/complexity/i']),
                'min_length'        => $num(['/minpasswordlength/i', '/min.*length/i']),
                'max_length'        => $num(['/maxpasswordlength/i', '/max.*length/i']),
                'max_age'           => $num(['/maxpasswordage/i', '/max.*age/i']),
                'min_age'           => $num(['/minpasswordage/i', '/min.*age/i']),
                'lockout_threshold' => $num(['/lockoutthreshold/i', '/lockout.*(threshold|count)/i']),
                'lockout_duration'  => $num(['/lockoutduration/i', '/lockout.*duration/i']),
            ],
            'capacity'   => $cap,
            'raw'        => $raw,
        ];
    }

    private function tryGet(string $path): mixed
    {
        try {
            return $this->get($path);
        } catch (\RuntimeException $e) {
            return null;
        }
    }

    /** Aplatit un tableau imbriqué : clés « partie.cle.sous-cle ». */
    private static function flatten(array $data, string $prefix, array &$out): void
    {
        foreach ($data as $k => $v) {
            $key = $prefix . '.' . $k;
            if (is_array($v)) {
                self::flatten($v, $key, $out);
            } else {
                $out[$key] = $v;
            }
        }
    }

    private function firstString(array $flat, array $patterns): string
    {
        foreach ($patterns as $re) {
            foreach ($flat as $k => $v) {
                if (is_string($v) && $v !== '' && preg_match($re, $k)) {
                    return $v;
                }
            }
        }
        return '';
    }

    private function firstNumber(array $flat, array $patterns): int
    {
        foreach ($patterns as $re) {
            foreach ($flat as $k => $v) {
                if ((is_int($v) || (is_string($v) && is_numeric($v))) && preg_match($re, $k)) {
                    return (int) $v;
                }
            }
        }
        return 0;
    }

    private function firstBool(array $flat, array $patterns): bool
    {
        foreach ($patterns as $re) {
            foreach ($flat as $k => $v) {
                if ((is_bool($v) || is_int($v)) && preg_match($re, $k)) {
                    return (bool) $v;
                }
            }
        }
        return false;
    }

    // ------------------------------------------------------------------
    // HTTP interne : GET uniquement, requêtes signées
    // ------------------------------------------------------------------

    /** Liste d'identifiants ; un produit non souscrit (403/404) donne une liste vide. */
    private function listOrEmpty(string $path): array
    {
        try {
            $r = $this->get($path);
            return is_array($r) ? $r : [];
        } catch (\RuntimeException $e) {
            if (preg_match('/\[OVH (403|404)\]/', $e->getMessage())) {
                return [];
            }
            throw $e;
        }
    }

    private function get(string $path): mixed
    {
        $url  = $this->endpoint . $path;
        $now  = time() + $this->getTimeDelta();
        $sig  = '$1$' . sha1($this->appSecret . '+' . $this->consumerKey . '+GET+' . $url . '++' . $now);

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json; charset=utf-8',
                'X-Ovh-Application: ' . $this->appKey,
                'X-Ovh-Consumer: ' . $this->consumerKey,
                'X-Ovh-Signature: ' . $sig,
                'X-Ovh-Timestamp: ' . $now,
            ],
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);
        $response = curl_exec($ch);
        $code     = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err      = curl_error($ch);
        curl_close($ch);

        if ($err !== '') {
            throw new \RuntimeException('Erreur cURL : ' . $err);
        }
        if ($response === '' || $response === false) {
            return null;
        }
        $data = json_decode((string) $response, true);
        if ($code >= 400) {
            $msg = is_array($data) ? ($data['message'] ?? ($data['errorCode'] ?? 'Erreur HTTP ' . $code)) : 'Erreur HTTP ' . $code;
            throw new \RuntimeException('[OVH ' . $code . '] ' . $msg);
        }
        return $data;
    }

    private function getTimeDelta(): int
    {
        if ($this->timeDelta === null) {
            $this->timeDelta = 0;
            $ch = curl_init($this->endpoint . '/auth/time');
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5]);
            $raw = curl_exec($ch);
            curl_close($ch);
            $ts = (int) json_decode((string) $raw, true);
            if ($ts > 0) {
                $this->timeDelta = $ts - time();
            }
        }
        return $this->timeDelta;
    }
}
