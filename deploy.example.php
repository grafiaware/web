<?php

/**
 * Šablona konfigurace deploye. Zkopírujte na deploy.local.php (gitignore) a doplňte credentials.
 * Credentials lze také dodat přes env — viz .env.deploy.example.
 *
 * Po #315: commonExcludes($site) vyžaduje slug site (stejný jako klíč `site` v profilu).
 * Klíč `exclude` lze i vynechat — ConfigLoader doplní commonExcludes($site) sám.
 *
 * @return array{
 *   default_profile: string,
 *   profiles: array<string, array<string, mixed>>
 * }
 */

declare(strict_types=1);

use Deploy\Config\DefaultPathSets;

$najdisi = 'najdisi';
$grafia = 'grafia';

return [
    // IDE Run / běh bez --profile=
    'default_profile' => 'najdisi-test',

    'profiles' => [
        'najdisi-test' => [
            'site' => $najdisi,
            'environment' => 'test',
            // Doménová složka relativně k CWD po FTP loginu (ne rodič s data/.ssh/…).
            // Alternativy: '/revoluce.org' (absolutní od FTP rootu), '.' (login CWD už je app root).
            'remote_root' => 'revoluce.org',
            'transport' => 'ftp',
            'include' => DefaultPathSets::commonIncludes(),
            'exclude' => DefaultPathSets::commonExcludes($najdisi),
            'protect' => DefaultPathSets::commonProtect(),
            'credentials' => [
                'host' => '', // nebo DEPLOY_FTP_HOST
                'user' => '',
                'password' => '',
                'port' => 21,
                'ssl' => false,
                'timeout' => 90, // sekundy pro ftp_connect / FTP_TIMEOUT_SEC
            ],
        ],

        'najdisi-production' => [
            'site' => $najdisi,
            'environment' => 'production',
            'remote_root' => 'TODO-domenova-slozka', // ověřit název na produkčním FTP
            'transport' => 'ftp',
            'include' => DefaultPathSets::commonIncludes(),
            'exclude' => DefaultPathSets::commonExcludes($najdisi),
            'protect' => DefaultPathSets::commonProtect(),
            'credentials' => [
                'host' => '',
                'user' => '',
                'password' => '',
                'port' => 21,
                'ssl' => false,
                'timeout' => 90,
            ],
        ],

        // Stub druhého site — struktura multi-site od MVP (bez povinných credentials)
        'grafia-test' => [
            'site' => $grafia,
            'environment' => 'test',
            'remote_root' => 'TODO-grafia-domena',
            'transport' => 'ftp',
            'include' => DefaultPathSets::commonIncludes(),
            'exclude' => DefaultPathSets::commonExcludes($grafia),
            'protect' => DefaultPathSets::commonProtect(),
            'credentials' => [
                'host' => '',
                'user' => '',
                'password' => '',
                'port' => 21,
                'timeout' => 90,
            ],
        ],
    ],
];
