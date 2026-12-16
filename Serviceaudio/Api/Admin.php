<?php
declare(strict_types=1);

namespace ClientFence\Mod\Serviceaudio\Api;

use ClientFence\Api\AbstractApi;
use ClientFence\Validation\Api\RequiredParams;

class Admin extends AbstractApi
{
    /**
     * Devuelve los servidores SonicPanel configurados en FOSSBilling.
     */
    public function server_get_pairs($data): array
    {
        $this->checkPermissions('serviceaudio', 'view_servers');

        $rows = $this->getDi()['db']->getAll(
            "SELECT id, name
             FROM service_hosting_server
             WHERE manager = :manager AND active = 1
             ORDER BY id ASC",
            [
                ':manager' => 'SonicPanel',
            ]
        );

        $result = [];

        foreach ($rows as $row) {
            $result[(int) $row['id']] = $row['name'];
        }

        return $result;
    }

    /**
     * Cambia el paquete de SonicPanel de un servicio existente.
     */
    /**
     * Obtiene los planes comerciales de streaming disponibles
     * para un servidor determinado.
     */
    #[RequiredParams([
        'server_id' => 'Servidor no especificado',
    ])]
    public function plans_get_pairs($data): array
    {
        $this->checkPermissions('serviceaudio', 'manage_accounts');

        $serverId = (int) $data['server_id'];

        if ($serverId <= 0) {
            throw new \ClientFence\InformationException(
                'Servidor de streaming no especificado.'
            );
        }

        $server = $this->getDi()['db']->getExistingModelById(
            'ServiceHostingServer',
            $serverId,
            'Servidor no encontrado'
        );

        if ((string) $server->manager !== 'SonicPanel') {
            throw new \ClientFence\InformationException(
                'El servidor seleccionado no utiliza SonicPanel.'
            );
        }

        $productService = $this->getDi()['mod_service']('product');

        $products = $productService->getPaginatedProducts([
            'type' => 'audio',
            'status' => 'enabled',
            'show_hidden' => true,
            'page' => 1,
            'per_page' => 100,
        ]);

        $pairs = [];

        foreach ($products['list'] ?? [] as $item) {
            $productId = (int) ($item['id'] ?? 0);

            if ($productId <= 0) {
                continue;
            }

            $product = $productService->findOneActiveById($productId);

            if (!$product || (string) $product->getType() !== 'audio') {
                continue;
            }

            $config = json_decode(
                (string) $product->getConfig(),
                true
            ) ?: [];

            if ((int) ($config['server_id'] ?? 0) !== $serverId) {
                continue;
            }

            $package = trim((string) ($config['package'] ?? ''));

            if ($package === '') {
                continue;
            }

            $pairs[(string) $productId] = [
                'title' => trim((string) $product->getTitle()),
                'package' => $package,
            ];
        }

        return $pairs;
    }

    #[RequiredParams([
        'order_id' => 'Orden no especificada',
        'package' => 'Paquete no especificado',
    ])]
    public function change_plan($data): bool
    {
        $this->checkPermissions('serviceaudio', 'manage_accounts');

        $order = $this->getDi()['db']->getExistingModelById(
            'ClientOrder',
            $data['order_id'],
            'Orden no encontrada'
        );

        $this->assertAudioOrder($order);

        $orderService = $this->getDi()['mod_service']('order');
        $model = $orderService->getOrderService($order);

        if (!$model instanceof \RedBeanPHP\OODBBean) {
            throw new \ClientFence\InformationException(
                'La orden seleccionada no tiene un servicio de streaming.'
            );
        }

        $package = trim((string) $data['package']);

        if ($package === '') {
            throw new \ClientFence\InformationException(
                'El paquete de SonicPanel no puede estar vacío.'
            );
        }

        $db = $this->getDi()['db'];
        $server = $db->getExistingModelById(
            'ServiceHostingServer',
            $model->service_audio_server_id,
            'Servidor de streaming no encontrado'
        );

        if ((string) $server->manager !== 'SonicPanel') {
            throw new \ClientFence\InformationException(
                'El servicio no pertenece a un servidor SonicPanel.'
            );
        }

        $service = $this->getDi()['mod_service']('serviceaudio');
        $availablePackages = $service->getSonicPanelPackages($server);

        if (!in_array($package, $availablePackages, true)) {
            throw new \ClientFence\InformationException(
                'El paquete seleccionado no existe en el servidor SonicPanel.'
            );
        }

        // Busca metadatos comerciales asociados exactamente a este paquete.
        $productService = $this->getDi()['mod_service']('product');
        $products = $productService->getPaginatedProducts([
            'type' => 'audio',
            'status' => 'enabled',
            'show_hidden' => true,
            'page' => 1,
            'per_page' => 100,
        ]);

        $matchingProduct = null;

        foreach ($products['list'] ?? [] as $item) {
            $productId = (int) ($item['id'] ?? 0);

            if ($productId <= 0) {
                continue;
            }

            $product = $productService->findOneActiveById($productId);

            if (!$product || (string) $product->getType() !== 'audio') {
                continue;
            }

            $config = json_decode((string) $product->getConfig(), true) ?: [];

            if (
                (int) ($config['server_id'] ?? 0) === (int) $server->id
                && trim((string) ($config['package'] ?? '')) === $package
            ) {
                $matchingProduct = $product;
                break;
            }
        }

        if ($matchingProduct) {
            return (bool) $service->changeAccountPlan(
                $order,
                $model,
                $matchingProduct
            );
        }

        // Paquete válido sin ficha comercial: no inventar características.
        $service->changeAccountPackage($order, $model, $package);

        $model->plan_name = $package;
        $model->listeners = '';
        $model->bitrate = '';
        $model->autodj = '';
        $model->storage = '';
        $model->updated_at = date('Y-m-d H:i:s');

        $db->store($model);

        return true;
    }

    /**
     * Envía al cliente los datos de conexión de su servicio de streaming.
     */
    #[RequiredParams(['order_id' => 'Orden no especificada'])]
    public function send_connection_data($data): bool
    {
        $this->checkPermissions('serviceaudio', 'manage_accounts');

        $order = $this->getDi()['db']->getExistingModelById(
            'ClientOrder',
            $data['order_id'],
            'Orden no encontrada'
        );

        $this->assertAudioOrder($order);

        $orderService = $this->getDi()['mod_service']('order');
        $model = $orderService->getOrderService($order);

        if (!$model instanceof \RedBeanPHP\OODBBean) {
            throw new \ClientFence\InformationException(
                'La orden seleccionada no tiene un servicio de streaming.'
            );
        }

        $service = $this->getDi()['mod_service']('serviceaudio');

        if (!$service->sendConnectionDataEmail($order, $model)) {
            throw new \ClientFence\InformationException(
                'No fue posible enviar los datos del servicio.'
            );
        }

        return true;
    }

    /**
     * Consulta los paquetes disponibles en SonicPanel.
     */
    #[RequiredParams(['server_id' => 'Servidor no especificado'])]
    public function packages_get_pairs($data): array
    {
        $this->checkPermissions('serviceaudio', 'manage_accounts');

        $server = $this->getDi()['db']->getExistingModelById(
            'ServiceHostingServer',
            $data['server_id'],
            'Servidor no encontrado'
        );

        if ((string) $server->manager !== 'SonicPanel') {
            throw new \ClientFence\Exception(
                'El servidor seleccionado no utiliza SonicPanel.'
            );
        }

        $service = $this->getDi()['mod_service']('serviceaudio');

        return $service->getSonicPanelPackages($server);
    }

    public function save_stream_password(array $data): bool
    {
        $this->checkPermissions('serviceaudio', 'manage_accounts');
        $orderId = (int) ($data['order_id'] ?? 0);

        if ($orderId <= 0) {
            throw new \ClientFence\InformationException(
                'Order ID is required'
            );
        }

        $order = $this->getDi()['db']->load('ClientOrder', $orderId);

        if (!$order) {
            throw new \ClientFence\InformationException(
                'Order not found'
            );
        }

        $this->assertAudioOrder($order);

        $orderService = $this->getDi()['mod_service']('order');
        $service = $orderService->getOrderService($order);

        if (!$service instanceof \RedBeanPHP\OODBBean) {
            throw new \ClientFence\InformationException(
                'Streaming service not found'
            );
        }

        $serviceaudio = $this->getDi()['mod_service']('serviceaudio');

        return $serviceaudio->saveStreamPassword(
            $order,
            $service,
            (string) ($data['stream_password'] ?? '')
        );
    }

    public function change_panel_password(array $data): bool
    {
        $this->checkPermissions('serviceaudio', 'manage_accounts');
        $orderId = (int) ($data['order_id'] ?? 0);

        if ($orderId <= 0) {
            throw new \ClientFence\InformationException(
                'Order ID is required'
            );
        }

        $newPassword = trim(
            (string) ($data['panel_password'] ?? '')
        );

        if ($newPassword === '') {
            throw new \ClientFence\InformationException(
                'La nueva contraseña del panel no puede estar vacía.'
            );
        }

        $order = $this->getDi()['db']->load('ClientOrder', $orderId);

        if (!$order) {
            throw new \ClientFence\InformationException(
                'Order not found'
            );
        }

        $this->assertAudioOrder($order);

        $orderService = $this->getDi()['mod_service']('order');
        $service = $orderService->getOrderService($order);

        if (!$service instanceof \RedBeanPHP\OODBBean) {
            throw new \ClientFence\InformationException(
                'Streaming service not found'
            );
        }

        $serviceaudio = $this->getDi()['mod_service']('serviceaudio');

        return $serviceaudio->changePanelPassword(
            $order,
            $service,
            $newPassword
        );
    }

    /**
     * Lista radios existentes en SonicPanel sin exponer contraseñas.
     */
    #[RequiredParams(['server_id' => 'Servidor no especificado'])]
    public function radios_get_structure(array $data): array
    {
        $this->checkPermissions('serviceaudio', 'manage_accounts');

        $serverId = (int) ($data['server_id'] ?? 0);
        if ($serverId <= 0) {
            throw new \ClientFence\InformationException(
                'Servidor de streaming no especificado.'
            );
        }

        $server = $this->getDi()['db']->getExistingModelById(
            'ServiceHostingServer',
            $serverId,
            'Servidor no encontrado'
        );

        if ((string) $server->manager !== 'SonicPanel') {
            throw new \ClientFence\InformationException(
                'El servidor seleccionado no utiliza SonicPanel.'
            );
        }

        $service = $this->getDi()['mod_service']('serviceaudio');
        $response = $service->getSonicPanelRadios($server);

        $allowedFields = [
            'username', 'owner', 'client_email', 'package',
            'port', 'dj_port', 'listeners_limit', 'bw_limit',
            'bitrate_limit', 'hosting_limit', 'autodj_limit',
            'active', 'domain', 'creationdate',
        ];

        $radios = [];

        $collectRadios = function ($node) use (&$collectRadios, &$radios, $allowedFields, $data) {
            if (!is_array($node)) {
                return;
            }

            if (isset($node['username']) && is_scalar($node['username'])) {
                $radio = [];
                foreach ($allowedFields as $field) {
                    if (isset($node[$field]) && is_scalar($node[$field])) {
                        $radio[$field] = $node[$field];
                    }
                }
                $username = trim((string) $radio['username']);
                $linked = $this->getDi()['db']->getAll(
                    'SELECT id FROM service_audio
                     WHERE service_audio_server_id = :server_id
                       AND username = :username
                     LIMIT 1',
                    [
                        ':server_id' => (int) $data['server_id'],
                        ':username' => $username,
                    ]
                );
                $radio['linked'] = !empty($linked);
                $radios[] = $radio;
                return;
            }

            foreach ($node as $value) {
                if (is_array($value)) {
                    $collectRadios($value);
                }
            }
        };

        $collectRadios($response);

        return [
            'count' => count($radios),
            'radios' => $radios,
        ];
    }

    /**
     * Contexto administrativo seguro de una radio SonicPanel.
     */
    private function getAdminRadioContext(array $data): array
    {
        $orderId = (int) ($data['order_id'] ?? 0);

        if ($orderId <= 0) {
            throw new \ClientFence\InformationException(
                'Orden de servicio no especificada.'
            );
        }

        $db = $this->getDi()['db'];
        $order = $db->getExistingModelById(
            'ClientOrder',
            $orderId,
            'Orden no encontrada'
        );

        $this->assertAudioOrder($order);

        $orderService = $this->getDi()['mod_service']('order');
        $model = $orderService->getOrderService($order);

        if (!$model instanceof \RedBeanPHP\OODBBean) {
            throw new \ClientFence\InformationException(
                'La orden no tiene un servicio de streaming asociado.'
            );
        }

        $server = $db->getExistingModelById(
            'ServiceHostingServer',
            $model->service_audio_server_id,
            'Servidor de streaming no encontrado'
        );

        if ((string) $server->manager !== 'SonicPanel') {
            throw new \ClientFence\InformationException(
                'El servicio no pertenece a un servidor SonicPanel.'
            );
        }

        $username = trim((string) $model->username);

        if ($username === '') {
            throw new \ClientFence\InformationException(
                'La cuenta no tiene usuario de SonicPanel.'
            );
        }

        $service = $this->getDi()['mod_service']('serviceaudio');
        $manager = $service->getServerManager($server);

        return [
            'order' => $order,
            'model' => $model,
            'server' => $server,
            'service' => $service,
            'manager' => $manager,
            'username' => $username,
        ];
    }

    /**
     * Estado de radio y AutoDJ para administración.
     */
    #[RequiredParams(['order_id' => 'Orden no especificada'])]
    public function radio_get_status(array $data): array
    {
        $this->checkPermissions('serviceaudio', 'manage_accounts');

        $ctx = $this->getAdminRadioContext($data);
        $manager = $ctx['manager'];

        if (!method_exists($manager, 'getRadioStatus')) {
            throw new \ClientFence\InformationException(
                'El Manager no permite consultar el estado de la radio.'
            );
        }

        $status = $manager->getRadioStatus($ctx['username']);
        $status['username'] = $ctx['username'];

        return $status;
    }

    /**
     * Estadísticas en vivo de una radio.
     */
    #[RequiredParams(['order_id' => 'Orden no especificada'])]
    public function radio_get_stats(array $data): array
    {
        $this->checkPermissions('serviceaudio', 'manage_accounts');

        $ctx = $this->getAdminRadioContext($data);
        $manager = $ctx['manager'];

        if (!method_exists($manager, 'getRadioStatsLive')) {
            throw new \ClientFence\InformationException(
                'El Manager no permite consultar estadísticas.'
            );
        }

        $stats = $manager->getRadioStatsLive($ctx['username']);

        $allowed = [
            'online', 'stream', 'autodj', 'radio_system',
            'song', 'artist', 'title', 'listeners',
            'peak_listeners', 'bitrate', 'unique_listeners',
            'djusername', 'history',
        ];

        $safe = [];

        foreach ($allowed as $field) {
            if (array_key_exists($field, $stats)) {
                $safe[$field] = $stats[$field];
            }
        }

        return $safe;
    }

    /**
     * Reproducción actual y canciones siguientes.
     */
    #[RequiredParams(['order_id' => 'Orden no especificada'])]
    public function radio_get_playback(array $data): array
    {
        $this->checkPermissions('serviceaudio', 'manage_accounts');

        $ctx = $this->getAdminRadioContext($data);
        $manager = $ctx['manager'];
        $username = $ctx['username'];

        $result = [];

        if (method_exists($manager, 'getAutoDjNextSong')) {
            $result['next_song'] = $manager->getAutoDjNextSong($username);
        }

        if (method_exists($manager, 'getAutoDjNextSongs')) {
            $result['next_songs'] = $manager->getAutoDjNextSongs($username);
        }

        return $result;
    }

    /**
     * Inicia la radio.
     */
    #[RequiredParams(['order_id' => 'Orden no especificada'])]
    public function radio_start(array $data): bool
    {
        $this->checkPermissions('serviceaudio', 'manage_accounts');

        $ctx = $this->getAdminRadioContext($data);
        $manager = $ctx['manager'];

        if (!method_exists($manager, 'startRadio')) {
            throw new \ClientFence\InformationException(
                'El Manager no permite iniciar la radio.'
            );
        }

        $manager->startRadio($ctx['username']);

        return true;
    }

    /**
     * Detiene la radio.
     */
    #[RequiredParams(['order_id' => 'Orden no especificada'])]
    public function radio_stop(array $data): bool
    {
        $this->checkPermissions('serviceaudio', 'manage_accounts');

        $ctx = $this->getAdminRadioContext($data);
        $manager = $ctx['manager'];

        if (!method_exists($manager, 'stopRadio')) {
            throw new \ClientFence\InformationException(
                'El Manager no permite detener la radio.'
            );
        }

        $manager->stopRadio($ctx['username']);

        return true;
    }

    /**
     * Reinicia la radio: detener y luego iniciar.
     */
    #[RequiredParams(['order_id' => 'Orden no especificada'])]
    public function radio_restart(array $data): bool
    {
        $this->checkPermissions('serviceaudio', 'manage_accounts');

        $ctx = $this->getAdminRadioContext($data);
        $manager = $ctx['manager'];
        $username = $ctx['username'];

        if (
            !method_exists($manager, 'stopRadio')
            || !method_exists($manager, 'startRadio')
        ) {
            throw new \ClientFence\InformationException(
                'El Manager no permite reiniciar la radio.'
            );
        }

        $manager->stopRadio($username);
        $manager->startRadio($username);

        return true;
    }

    /**
     * Inicia AutoDJ.
     */
    #[RequiredParams(['order_id' => 'Orden no especificada'])]
    public function autodj_start(array $data): bool
    {
        $this->checkPermissions('serviceaudio', 'manage_accounts');

        $ctx = $this->getAdminRadioContext($data);
        $manager = $ctx['manager'];

        if (!method_exists($manager, 'startAutoDj')) {
            throw new \ClientFence\InformationException(
                'El Manager no permite iniciar AutoDJ.'
            );
        }

        $manager->startAutoDj($ctx['username']);

        return true;
    }

    /**
     * Detiene AutoDJ.
     */
    #[RequiredParams(['order_id' => 'Orden no especificada'])]
    public function autodj_stop(array $data): bool
    {
        $this->checkPermissions('serviceaudio', 'manage_accounts');

        $ctx = $this->getAdminRadioContext($data);
        $manager = $ctx['manager'];

        if (!method_exists($manager, 'stopAutoDj')) {
            throw new \ClientFence\InformationException(
                'El Manager no permite detener AutoDJ.'
            );
        }

        $manager->stopAutoDj($ctx['username']);

        return true;
    }

    private function assertAudioOrder(\Model_ClientOrder $order): void
    {
        if ((string) $order->service_type !== 'audio') {
            throw new \ClientFence\InformationException(
                'La orden seleccionada no corresponde a un servicio de audio.'
            );
        }
    }

}
