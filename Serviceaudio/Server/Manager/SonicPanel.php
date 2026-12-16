<?php
declare(strict_types=1);

/**
 * FOSSBilling SonicPanel Server Manager
 *
 * Generic SonicPanel API integration.
 *
 * Supported:
 * - packs
 * - create
 * - suspend
 * - unsuspend
 * - change
 * - changepass
 * - terminate
 *
 * Configuration is supplied by FOSSBilling Server Manager.
 */

class Server_Manager_SonicPanel extends Server_Manager
{
    private array $lastResponse = [];

    public static function getForm(): array
    {
        return [
            'label' => 'SonicPanel',
            'form' => [
                'credentials' => [
                    'fields' => [
                        [
                            'name' => 'host',
                            'type' => 'text',
                            'label' => __trans('Hostname'),
                            'placeholder' => __trans('SonicPanel hostname'),
                            'required' => true,
                        ],
                        [
                            'name' => 'port',
                            'type' => 'text',
                            'label' => __trans('Port'),
                            'placeholder' => '8080',
                            'required' => true,
                        ],
                        [
                            'name' => 'username',
                            'type' => 'text',
                            'label' => __trans('Username'),
                            'placeholder' => __trans('SonicPanel username or reseller'),
                            'required' => true,
                        ],
                        [
                            'name' => 'accesshash',
                            'type' => 'text',
                            'label' => __trans('API Key'),
                            'placeholder' => __trans('SonicPanel API key'),
                            'required' => true,
                            'secret' => true,
                        ],
                    ],
                ],
            ],
        ];
    }

    public static function getSecretFields(): array
    {
        return ['accesshash'];
    }

    public function init(): void
    {
        parent::init();

        $this->_config['host'] = trim((string) ($this->_config['host'] ?? ''));
        $this->_config['username'] = trim((string) ($this->_config['username'] ?? ''));
        $this->_config['accesshash'] = trim((string) ($this->_config['accesshash'] ?? ''));

        if ($this->_config['host'] === '') {
            throw new Server_Exception('SonicPanel hostname is required.');
        }

        if ($this->_config['username'] === '') {
            throw new Server_Exception('SonicPanel username is required.');
        }

        if ($this->_config['accesshash'] === '') {
            throw new Server_Exception('SonicPanel API key is required.');
        }

        $port = (int) ($this->_config['port'] ?? 2087);

        if ($port <= 0 || $port > 65535) {
            throw new Server_Exception('Invalid SonicPanel port.');
        }

        $this->_config['port'] = $port;
    }

    public function getLoginUrl(Server_Account $account = null): string
    {
        $host = trim((string) $this->_config['host']);
        $host = preg_replace('#^https?://#i', '', $host);
        $host = trim((string) $host, '/');

        return 'https://' . $host;
    }

    public function getResellerLoginUrl(Server_Account $account = null): string
    {
        return $this->getBaseUrl();
    }

    public function testConnection(): bool
    {
        $this->request('packs');

        return true;
    }

    public function synchronizeAccount(Server_Account $account): never
    {
        throw new Server_Exception(
            ':type: does not support :action:',
            [
                ':type' => 'SonicPanel',
                ':action' => 'synchronize account',
            ]
        );
    }

    public function createAccount(Server_Account $account): bool
    {
        $package = $this->getSonicPanelPackage($account);

        $client = $account->getClient();

        if (!$client) {
            throw new Server_Exception('SonicPanel requires a client.');
        }

        $username = trim((string) $account->getUsername());
        $password = (string) $account->getPassword();

        if ($username === '') {
            throw new Server_Exception('SonicPanel username is missing.');
        }

        if ($password === '') {
            throw new Server_Exception('SonicPanel password is missing.');
        }

        $email = trim((string) $client->getEmail());

        if ($email === '') {
            throw new Server_Exception('Client email is required by SonicPanel.');
        }

        $response = $this->executeCommand('create', [
            'package' => $package,
            'rad_username' => $username,
            'client_email' => $email,
            'panel_pass' => $password,
            'send_email' => 'yes',
        ]);

        /*
         * SonicPanel returns additional information such as:
         * username, port and radminpass.
         *
         * The FOSSBilling account already owns the username/password
         * used for creation, so we deliberately do not overwrite the
         * FOSSBilling core model here.
         */
        return $response['result'] === 'complete';
    }

    public function suspendAccount(
        Server_Account $account,
        bool $suspend = true
    ): bool {
        if (!$suspend) {
            return $this->unsuspendAccount($account);
        }

        $this->executeCommand('suspend', [
            'rad_username' => $this->getAccountUsername($account),
        ]);

        return true;
    }

    public function unsuspendAccount(Server_Account $account): bool
    {
        $this->executeCommand('unsuspend', [
            'rad_username' => $this->getAccountUsername($account),
        ]);

        return true;
    }

    public function cancelAccount(Server_Account $account): bool
    {
        $this->executeCommand('terminate', [
            'rad_username' => $this->getAccountUsername($account),
        ]);

        return true;
    }

    public function changeAccountPackage(
        Server_Account $account,
        Server_Package $package
    ): bool {
        $sonicPackage = trim((string) $package->getCustomValue('sonicpanel_package'));

        if ($sonicPackage === '') {
            $sonicPackage = trim((string) $package->getName());
        }

        if ($sonicPackage === '') {
            throw new Server_Exception('SonicPanel package is missing.');
        }

        $this->executeCommand('change', [
            'rad_username' => $this->getAccountUsername($account),
            'pack' => $sonicPackage,
        ]);

        return true;
    }

    public function changeAccountPassword(
        Server_Account $account,
        string $newPassword
    ): bool {
        if ($newPassword === '') {
            throw new Server_Exception('New SonicPanel password is required.');
        }

        $this->executeCommand('changepass', [
            'rad_username' => $this->getAccountUsername($account),
            'password' => $newPassword,
        ]);

        return true;
    }

    public function changeAccountUsername(
        Server_Account $account,
        string $newUsername
    ): never {
        throw new Server_Exception(
            ':type: does not support :action:',
            [
                ':type' => 'SonicPanel',
                ':action' => 'change username',
            ]
        );
    }

    public function changeAccountDomain(
        Server_Account $account,
        string $newDomain
    ): never {
        throw new Server_Exception(
            ':type: does not support :action:',
            [
                ':type' => 'SonicPanel',
                ':action' => 'change domain',
            ]
        );
    }

    public function changeAccountIp(
        Server_Account $account,
        string $newIp
    ): never {
        throw new Server_Exception(
            ':type: does not support :action:',
            [
                ':type' => 'SonicPanel',
                ':action' => 'change IP',
            ]
        );
    }

    /**
     * Return available SonicPanel radio packages.
     *
     * @return string[]
     */
    public function getPackages(): array
    {
        $response = $this->request('packs');
        $content = trim($response->getContent());

        if ($content === '') {
            return [];
        }

        $packages = array_map(
            static fn(string $package): string => trim($package),
            explode(',', $content)
        );

        return array_values(
            array_filter(
                array_unique($packages),
                static fn(string $package): bool => $package !== ''
            )
        );
    }

    /**
     * Return all existing radios from SonicPanel.
     *
     * Read-only API operation.
     */
    public function getAllRadios(): array
    {
        return $this->executeCommand('all_radios');
    }

    /**
     * Return details for one existing SonicPanel radio.
     *
     * Read-only API operation.
     */
    public function getRadio(string $username): array
    {
        $username = trim($username);

        if ($username === '') {
            throw new Server_Exception('SonicPanel radio username is required.');
        }

        return $this->executeCommand('get_radio', [
            'rad_username' => $username,
        ]);
    }

    /**
     * Estado de radio y AutoDJ. SonicPanel responde complete, online u offline.
     */
    public function getRadioStatus(string $username): array
    {
        return $this->executeCommand('status', [
            'rad_username' => $this->requiredUsername($username),
        ], ['complete', 'online', 'offline']);
    }

    public function getRadioStatsLive(string $username): array
    {
        return $this->executeCommand('get_radio_stats_live', [
            'rad_username' => $this->requiredUsername($username),
        ]);
    }

    public function getAutoDjNextSong(string $username): array
    {
        return $this->executeCommand('autodj_next_song', [
            'rad_username' => $this->requiredUsername($username),
        ]);
    }

    public function getAutoDjNextSongs(string $username): array
    {
        return $this->executeCommand('autodj_next_songs', [
            'rad_username' => $this->requiredUsername($username),
        ]);
    }

    public function getAllAutoDjs(): array
    {
        return $this->executeCommand('all_autodjs');
    }

    public function startRadio(string $username): array
    {
        return $this->executeCommand('startradio', [
            'rad_username' => $this->requiredUsername($username),
        ]);
    }

    public function stopRadio(string $username): array
    {
        return $this->executeCommand('stopradio', [
            'rad_username' => $this->requiredUsername($username),
        ]);
    }

    public function startAutoDj(string $username): array
    {
        return $this->executeCommand('startautodj', [
            'rad_username' => $this->requiredUsername($username),
        ]);
    }

    public function stopAutoDj(string $username): array
    {
        return $this->executeCommand('stopautodj', [
            'rad_username' => $this->requiredUsername($username),
        ]);
    }

    public function getDjList(string $username): array
    {
        return $this->executeCommand('dj_list', [
            'rad_username' => $this->requiredUsername($username),
        ]);
    }

    public function addDj(string $radioUsername, array $dj): array
    {
        return $this->executeCommand('add_dj', array_merge([
            'rad_username' => $this->requiredUsername($radioUsername),
        ], $dj));
    }

    public function updateDj(string $radioUsername, array $dj): array
    {
        return $this->executeCommand('update_dj', array_merge([
            'rad_username' => $this->requiredUsername($radioUsername),
        ], $dj));
    }

    public function deleteDj(string $radioUsername, string $djUsername): array
    {
        return $this->executeCommand('delete_dj', [
            'rad_username' => $this->requiredUsername($radioUsername),
            'dj_username' => trim($djUsername),
        ]);
    }

    private function requiredUsername(string $username): string
    {
        $username = trim($username);
        if ($username === '') {
            throw new Server_Exception('SonicPanel radio username is required.');
        }

        return $username;
    }

    /**
     * Return the last decoded SonicPanel response.
     */
    public function getLastResponse(): array
    {
        return $this->lastResponse;
    }

    private function getSonicPanelPackage(Server_Account $account): string
    {
        $package = $account->getPackage();

        if (!$package) {
            throw new Server_Exception('SonicPanel package is missing.');
        }

        $customPackage = trim(
            (string) $package->getCustomValue('sonicpanel_package')
        );

        if ($customPackage !== '') {
            return $customPackage;
        }

        $packageName = trim((string) $package->getName());

        if ($packageName === '') {
            throw new Server_Exception('SonicPanel package is missing.');
        }

        return $packageName;
    }

    private function getAccountUsername(Server_Account $account): string
    {
        $username = trim((string) $account->getUsername());

        if ($username === '') {
            throw new Server_Exception('SonicPanel account username is missing.');
        }

        return $username;
    }

    private function getBaseUrl(): string
    {
        $host = trim((string) $this->_config['host']);
        $port = (int) $this->_config['port'];

        $host = preg_replace('#^https?://#i', '', $host);
        $host = trim((string) $host, '/');

        return 'https://' . $host . ':' . $port;
    }

    private function request(string $action, array $params = [])
    {
        $url = $this->getBaseUrl() . '/api/sonic_api.php';

        $payload = array_merge(
            [
                'cmd' => $action,
                'owner' => $this->_config['username'],
                'key' => $this->_config['accesshash'],
            ],
            $params
        );

        try {
            $verifyTls = ClientFence\Tools::normalizeBoolean(
                $this->_config['config']['tls_verify'] ?? true,
                true
            );

            $client = $this->getHttpClient()->withOptions([
                'verify_peer' => $verifyTls,
                'verify_host' => $verifyTls,
                'timeout' => 60,
            ]);

            return $client->request('POST', $url, [
                'body' => $payload,
            ]);
        } catch (\Throwable $e) {
            throw new Server_Exception(
                'Unable to connect to SonicPanel API: :error',
                [
                    ':error' => $e->getMessage(),
                ]
            );
        }
    }

    private function executeCommand(string $command, array $params = [], array $acceptedResults = ['complete']): array
    {
        try {
            $response = $this->request($command, $params);

            $statusCode = $response->getStatusCode();
            $content = trim($response->getContent());

            if ($statusCode === 401) {
                throw new Server_Exception(
                    'SonicPanel API authentication failed. Check the username and API key.'
                );
            }

            if ($statusCode === 500) {
                throw new Server_Exception(
                    'SonicPanel API rejected the request or temporarily blocked the source IP.'
                );
            }

            if ($statusCode < 200 || $statusCode >= 300) {
                throw new Server_Exception(
                    'SonicPanel API returned HTTP :code.',
                    [
                        ':code' => (string) $statusCode,
                    ]
                );
            }

            $data = json_decode($content, true);

            if (!is_array($data)) {
                throw new Server_Exception(
                    'SonicPanel returned an invalid response.'
                );
            }

            $this->lastResponse = $data;

            if (!in_array((string) ($data['result'] ?? ''), $acceptedResults, true)) {
                $message =
                    $data['error']
                    ?? $data['error_message']
                    ?? $data['message']
                    ?? $data['result']
                    ?? 'SonicPanel rejected the operation.';

                throw new Server_Exception(
                    'SonicPanel: :message',
                    [
                        ':message' => (string) $message,
                    ]
                );
            }

            return $data;

        } catch (\Throwable $e) {

            throw $e;
        }
    }
}
