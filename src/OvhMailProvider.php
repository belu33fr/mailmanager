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

    public function testConnection(): bool
    {
        $me = $this->get('/me');
        if (!is_array($me) || !isset($me['nichandle'])) {
            throw new \RuntimeException('Réponse inattendue de l\'API OVH.');
        }
        return true;
    }

    public function listServers(): array
    {
        $servers = [];

        // MX Plan : un « serveur » par domaine de messagerie
        foreach ($this->listOrEmpty('/email/domain') as $domain) {
            $servers[] = ['ref' => 'mxplan:' . $domain, 'name' => (string) $domain, 'type' => 'standard', 'product' => 'MX Plan'];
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
