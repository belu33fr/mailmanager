<?php

namespace GlpiPlugin\Mailmanager;

class MailProviderFactory
{
    /** Hébergeurs pris en charge (MS365 et autres : à venir). */
    private const PROVIDERS = [
        'ovh' => OvhMailProvider::class,
    ];

    public static function create(string $type, array $credentials, string $endpoint = ''): MailProviderInterface
    {
        if (!isset(self::PROVIDERS[$type])) {
            throw new \InvalidArgumentException("Hébergeur '$type' non pris en charge.");
        }
        $class = self::PROVIDERS[$type];
        return new $class($credentials, $endpoint);
    }

    /** @return array<string,string> */
    public static function getAvailableProviders(): array
    {
        $result = [];
        foreach (self::PROVIDERS as $type => $class) {
            $result[$type] = $class::getLabel();
        }
        return $result;
    }

    public static function getCredentialFields(string $type): array
    {
        return isset(self::PROVIDERS[$type]) ? self::PROVIDERS[$type]::getCredentialFields() : [];
    }

    public static function getEndpoints(string $type): array
    {
        return isset(self::PROVIDERS[$type]) ? self::PROVIDERS[$type]::getEndpoints() : [];
    }

    public static function getLabel(string $type): string
    {
        return isset(self::PROVIDERS[$type]) ? self::PROVIDERS[$type]::getLabel() : $type;
    }
}
