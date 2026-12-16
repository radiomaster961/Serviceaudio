<?php
declare(strict_types=1);

namespace ClientFence\Mod\Serviceaudio\Api;

use ClientFence\Api\AbstractApi;

class Client extends AbstractApi
{
    /**
     * Devuelve la URL de acceso al panel de streaming.
     */
    public function get_login_url(array $data): string
    {
        if (!isset($data['order_id'])) {
            throw new \ClientFence\Exception('Order ID is required');
        }

        $identity = $this->getIdentity();

        $order = $this->getDi()['db']->findOne(
            'ClientOrder',
            'id = ? and client_id = ?',
            [
                $data['order_id'],
                $identity->id,
            ]
        );

        if (!$order instanceof \Model_ClientOrder) {
            throw new \ClientFence\InformationException('Order not found');
        }

        $orderService = $this->getDi()['mod_service']('order');
        $orderService->assertOrderUsable($order);

        $service = $orderService->getOrderService($order);

        if (!$service instanceof \RedBeanPHP\OODBBean) {
            throw new \ClientFence\InformationException('Streaming service not found');
        }

        if ($order->status !== \Model_ClientOrder::STATUS_ACTIVE) {
            throw new \ClientFence\InformationException('Order is not activated');
        }

        $serviceaudio = $this->getDi()['mod_service']('serviceaudio');

        return $serviceaudio->generateLoginUrl($service);
    }

    /**
     * Consulta estadísticas en vivo de la radio propia del cliente.
     * La caché evita repetir llamadas a SonicPanel en cada actualización.
     */
    public function get_stats(array $data): array
    {
        [$order, $model, $manager] = $this->getOwnedRadio($data);

        $cache = $this->getDi()['rate_limit_cache'];
        $item = $cache->getItem('serviceaudio_stats_' . (int) $order->id);

        if ($item->isHit() && is_array($item->get())) {
            return $item->get();
        }

        $result = $manager->getRadioStatsLive((string) $model->username);

        $allowed = [
            'online', 'stream', 'autodj', 'radio_system',
            'song', 'artist', 'title', 'listeners',
            'peak_listeners', 'bitrate', 'unique_listeners',
            'djusername', 'history',
        ];

        $safe = array_intersect_key($result, array_flip($allowed));
        $cache->save(
            $item->set($safe)->expiresAfter(15)
        );

        return $safe;
    }

    /**
     * Estado actual de la radio y AutoDJ.
     */
    public function get_status(array $data): array
    {
        [$order, $model, $manager] = $this->getOwnedRadio($data);

        return $manager->getRadioStatus((string) $model->username);
    }

    /**
     * Canciones siguientes de la programación AutoDJ.
     */
    public function get_playback(array $data): array
    {
        [$order, $model, $manager] = $this->getOwnedRadio($data);

        if (!$this->hasAutoDj($model->autodj)) {
            return ['available' => false, 'message' => 'AutoDJ no incluido en tu plan.'];
        }

        return [
            'available' => true,
            'next_song' => $manager->getAutoDjNextSong((string) $model->username),
            'next_songs' => $manager->getAutoDjNextSongs((string) $model->username),
        ];
    }

    /**
     * Resuelve y valida que la radio pertenezca al cliente autenticado.
     */
    private function getOwnedRadio(array $data): array
    {
        $orderId = (int) ($data['order_id'] ?? 0);
        if ($orderId <= 0) {
            throw new \ClientFence\InformationException('Order ID is required');
        }

        $identity = $this->getIdentity();
        $db = $this->getDi()['db'];

        $order = $db->findOne(
            'ClientOrder',
            'id = ? and client_id = ?',
            [$orderId, $identity->id]
        );

        if (!$order instanceof \Model_ClientOrder) {
            throw new \ClientFence\InformationException('Order not found');
        }

        $this->getDi()['mod_service']('order')->assertOrderUsable($order);

        if ($order->status !== \Model_ClientOrder::STATUS_ACTIVE) {
            throw new \ClientFence\InformationException('Order is not activated');
        }

        if ((string) $order->service_type !== 'audio') {
            throw new \ClientFence\InformationException('This order is not an audio service');
        }

        $model = $this->getDi()['mod_service']('order')->getOrderService($order);
        if (!$model instanceof \RedBeanPHP\OODBBean) {
            throw new \ClientFence\InformationException('Streaming service not found');
        }

        $server = $db->getExistingModelById(
            'ServiceHostingServer',
            $model->service_audio_server_id,
            'Streaming server not found'
        );

        if ((string) $server->manager !== 'SonicPanel') {
            throw new \ClientFence\InformationException('This server does not use SonicPanel');
        }

        $manager = $this->getDi()['mod_service']('serviceaudio')->getServerManager($server);

        return [$order, $model, $manager];
    }

    private function hasAutoDj(mixed $value): bool
    {
        return in_array(
            strtolower(trim((string) $value)),
            ['1', 'yes', 'si', 'sí', 'true', 'included', 'ilimitado'],
            true
        );
    }

}
