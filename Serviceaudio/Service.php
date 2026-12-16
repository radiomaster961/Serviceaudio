<?php
declare(strict_types=1);

namespace ClientFence\Mod\Serviceaudio;

use ClientFence\Exception;
use ClientFence\InformationException;
use ClientFence\InjectionAwareInterface;
use ClientFence\Interfaces\WidgetProviderInterface;
use ClientFence\Tools;

class Service implements InjectionAwareInterface, WidgetProviderInterface
{
    protected ?\Pimple\Container $di = null;

    public const PASSWORD_PLACEHOLDER = '********';

    /**
     * Órdenes de audio incluidas en facturas cuyo pago acaba de confirmarse.
     * Se conserva durante esta petición para corregir la entidad Doctrine
     * justo antes de que el núcleo active la orden desde el ítem de factura.
     */
    private static array $invoicePaidAudioOrders = [];

    public function __construct()
    {
    }

    public function setDi(\Pimple\Container $di): void
    {
        $this->di = $di;
    }

    public function getDi(): ?\Pimple\Container
    {
        return $this->di;
    }

    public function getModulePermissions(): array
    {
        return [
            'manage_settings' => [],
            'manage_accounts' => [
                'type' => 'bool',
                'display_name' => __trans('Administrar servicios de audio'),
                'description' => __trans('Permite crear, modificar, suspender y cancelar cuentas de streaming de audio.'),
            ],
            'view_servers' => [
                'type' => 'bool',
                'display_name' => __trans('Ver servidores de audio'),
                'description' => __trans('Permite consultar los servidores SonicPanel y sus paquetes disponibles.'),
            ],
        ];
    }
    /**
     * Crea las tablas necesarias para el módulo al instalarlo.
     */
    public function install(): bool
    {
        $sql = '
            CREATE TABLE IF NOT EXISTS `service_audio` (
                `id` bigint(20) NOT NULL AUTO_INCREMENT,
                `client_id` bigint(20) DEFAULT NULL,
                `service_audio_server_id` bigint(20) DEFAULT NULL,
                `sonicpanel_package` varchar(255) DEFAULT NULL,
                `package` varchar(255) DEFAULT NULL,
                `plan_name` varchar(255) DEFAULT NULL,
                `listeners` varchar(50) DEFAULT NULL,
                `bitrate` varchar(50) DEFAULT NULL,
                `autodj` varchar(50) DEFAULT NULL,
                `storage` varchar(50) DEFAULT NULL,
                `ip` varchar(45) DEFAULT NULL,
                `hostname` varchar(255) DEFAULT NULL,
                `port` varchar(20) DEFAULT NULL,
                `username` varchar(255) DEFAULT NULL,
                `pass` varchar(255) DEFAULT NULL,
                `stream_url` varchar(255) DEFAULT NULL,
                `stream_password` varchar(255) DEFAULT NULL,
                `panel_password` varchar(255) DEFAULT NULL,
                `status` varchar(50) DEFAULT NULL,
                `created_at` datetime DEFAULT NULL,
                `updated_at` datetime DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `client_id_idx` (`client_id`),
                KEY `service_audio_server_id_idx` (`service_audio_server_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci
        ';

        $this->di['db']->exec($sql);

        // Completa columnas faltantes en instalaciones anteriores.
        $columns = $this->di['db']->getAll('SHOW COLUMNS FROM `service_audio`');
        $existingColumns = array_column($columns, 'Field');

        $requiredColumns = [
            'stream_url' => 'varchar(255) DEFAULT NULL',
            'stream_password' => 'varchar(255) DEFAULT NULL',
            'panel_password' => 'varchar(255) DEFAULT NULL',
        ];

        foreach ($requiredColumns as $column => $definition) {
            if (!in_array($column, $existingColumns, true)) {
                $this->di['db']->exec(
                    "ALTER TABLE `service_audio` ADD COLUMN `$column` $definition"
                );
            }
        }



        $this->installAudioListIconIntegration();
        $this->installAudioManageHeaderIconIntegration();
        $this->installOrderImportIntegration();

        return true;
    }



    private function installAudioManageHeaderIconIntegration(): bool
    {
        $path = dirname(__DIR__, 2) . '/themes/palisade/html/mod_order_manage.html.twig';

        if (!is_file($path) || !is_readable($path) || !is_writable($path)) {
            throw new \RuntimeException('Plantilla de gestión no accesible para integrar el icono Serviceaudio.');
        }

        $content = file_get_contents($path);
        if ($content === false) {
            throw new \RuntimeException('No se pudo leer la plantilla de gestión.');
        }

        $oldIcon = <<<'TWIG'
{% set icon = { 'hosting': 'server', 'domain': 'world', 'license': 'key', 'apikey': 'key', 'downloadable': 'folder' }[order.service_type]|default(service_type(order.service_type).icon ?? 'apps') %}
TWIG;

        $newIcon = <<<'TWIG'
{% set icon = order.service_type == 'audio' ? 'radio-tower' : ({ 'hosting': 'server', 'domain': 'world', 'license': 'key', 'apikey': 'key', 'downloadable': 'folder' }[order.service_type]|default(service_type(order.service_type).icon ?? 'apps')) %}
TWIG;

        $changed = false;

        if (strpos($content, $newIcon) === false) {
            if (strpos($content, $oldIcon) === false) {
                throw new \RuntimeException('No se encontró la asignación original del icono en la plantilla de gestión.');
            }
            $content = str_replace($oldIcon, $newIcon, $content, $count);
            if ($count !== 1) {
                throw new \RuntimeException('No se pudo actualizar de forma segura el icono de gestión.');
            }
            $changed = true;
        }

        $sprite = <<<'SVG'
        <svg xmlns="http://www.w3.org/2000/svg" aria-hidden="true" style="position:absolute;width:0;height:0;overflow:hidden">
            <symbol id="radio-tower" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M4.9 16.1C1 12.2 1 5.8 4.9 1.9"/>
                <path d="M7.8 4.7a6.14 6.14 0 0 0-.8 7.5"/>
                <circle cx="12" cy="9" r="2"/>
                <path d="M16.2 4.8c2 2 2.26 5.11.8 7.47"/>
                <path d="M19.1 1.9a9.96 9.96 0 0 1 0 14.1"/>
                <path d="M9.5 18h5"/>
                <path d="m8 22 4-11 4 11"/>
            </symbol>
        </svg>
SVG;

        if (strpos($content, '<symbol id="radio-tower"') === false) {
            $anchor = "{{ render_widgets('client.order.manage.content.start', { 'order': order }) }}";
            $pos = strpos($content, $anchor);

            if ($pos === false) {
                throw new \RuntimeException('No se encontró el punto de inserción del símbolo en la plantilla de gestión.');
            }

            $pos += strlen($anchor);
            $content = substr($content, 0, $pos) . "\n" . $sprite . "\n" . substr($content, $pos);
            $changed = true;
        }

        if (!$changed) {
            return true;
        }

        if (!copy($path, $path . '.bak_serviceaudio_manage_icon_' . date('Ymd_His'))) {
            throw new \RuntimeException('No se pudo respaldar la plantilla de gestión.');
        }

        $tmp = $path . '.tmp_' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $content, LOCK_EX) === false || !rename($tmp, $path)) {
            @unlink($tmp);
            throw new \RuntimeException('No se pudo guardar la plantilla de gestión.');
        }

        return true;
    }

    private function installAudioListIconIntegration(): bool
    {
        $path = dirname(__DIR__) . '/Order/templates/client/mod_order_list.html.twig';
        if (!is_file($path) || !is_readable($path) || !is_writable($path)) {
            throw new \RuntimeException('Plantilla Order no accesible para integrar el icono Serviceaudio.');
        }

        $content = file_get_contents($path);
        if ($content === false) {
            throw new \RuntimeException('No se pudo leer la plantilla Order.');
        }

        $sprite = <<<'SVG'
        <svg xmlns="http://www.w3.org/2000/svg" aria-hidden="true" style="position:absolute;width:0;height:0;overflow:hidden">
            <symbol id="radio-tower" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M4.9 16.1C1 12.2 1 5.8 4.9 1.9"/>
                <path d="M7.8 4.7a6.14 6.14 0 0 0-.8 7.5"/>
                <circle cx="12" cy="9" r="2"/>
                <path d="M16.2 4.8c2 2 2.26 5.11.8 7.47"/>
                <path d="M19.1 1.9a9.96 9.96 0 0 1 0 14.1"/>
                <path d="M9.5 18h5"/>
                <path d="m8 22 4-11 4 11"/>
            </symbol>
        </svg>
SVG;

        $spriteExists = strpos($content, '<symbol id="radio-tower"') !== false;
        $iconExists = preg_match('~\{% if order\.service_type == [\'"]audio[\'"] %\}.*?<use href="#radio-tower"\s*/>.*?\{% endif %\}~s', $content);

        if ($spriteExists && $iconExists) {
            return true;
        }

        if (!$iconExists) {
            $pattern = '~<span class="clientfence-hosting-monogram" aria-hidden="true"><svg class="icon"><use href="#\{\{.*?\}\}"/></svg></span>~s';
            $replacement = '{% if order.service_type == \'audio\' %}<span class="clientfence-hosting-monogram" aria-hidden="true"><svg class="icon icon-sm" aria-hidden="true"><use href="#radio-tower"/></svg></span>{% else %}<span class="clientfence-hosting-monogram" aria-hidden="true"><svg class="icon"><use href="#{{ { \'hosting\': \'server\', \'domain\': \'world\', \'license\': \'key\', \'apikey\': \'key\', \'downloadable\': \'folder\' }[order.service_type]|default(\'apps\') }}"/></svg></span>{% endif %}';
            $updated = preg_replace($pattern, $replacement, $content, 1, $count);
            if ($updated === null || $count !== 1) {
                throw new \RuntimeException('Plantilla Order incompatible: no se aplicaron cambios.');
            }
            $content = $updated;
        }

        if (!$spriteExists) {
            $anchor = '{% block content %}';
            $pos = strpos($content, $anchor);
            if ($pos === false) {
                throw new \RuntimeException('No se encontró block content en plantilla Order.');
            }
            $pos += strlen($anchor);
            $content = substr($content, 0, $pos) . "\n" . $sprite . "\n" . substr($content, $pos);
        }

        if (!copy($path, $path . '.bak_serviceaudio_' . date('Ymd_His'))) {
            throw new \RuntimeException('No se pudo respaldar plantilla Order.');
        }
        $tmp = $path . '.tmp_' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $content, LOCK_EX) === false || !rename($tmp, $path)) {
            @unlink($tmp);
            throw new \RuntimeException('No se pudo guardar plantilla Order.');
        }
        return true;
    }


    private function installOrderImportIntegration(): bool
    {
        $path = dirname(__DIR__) . '/Order/templates/admin/mod_order_new.html.twig';

        if (!is_file($path) || !is_readable($path) || !is_writable($path)) {
            throw new \RuntimeException('Plantilla de pedidos admin no accesible para integrar Serviceaudio.');
        }

        $content = file_get_contents($path);
        if ($content === false) {
            throw new \RuntimeException('No se pudo leer la plantilla de pedidos admin.');
        }

        $checkboxMarker = "(p.type === 'dnshosting' || p.type === 'audio')";
        $checkboxChanged = false;

        if (strpos($content, $checkboxMarker) === false) {
            $oldCheckbox = "p.type === 'dnshosting' ? '' :";

            if (substr_count($content, $oldCheckbox) !== 1) {
                throw new \RuntimeException('No se encontró la condición original de la casilla general.');
            }

            $content = str_replace($oldCheckbox, $checkboxMarker . " ? '' :", $content);
            $checkboxChanged = true;
        }

        $markers = [
            "render_widgets('admin.order.new.product')",
            "w.render(it, p, render)",
            "w.serialize(it, p, item.config)",
            "w.handleInput(e, it, product(it.productId), render)",
            "w.productChanged(it)",
            "w.handleClick(e, it, p, render)",
        ];

        $present = 0;
        foreach ($markers as $marker) {
            if (strpos($content, $marker) !== false) {
                $present++;
            }
        }

        if ($present === count($markers) && !$checkboxChanged) {
            return true;
        }

        $replace = function (string $pattern, string $insert, string $label) use (&$content): void {
            $count = 0;
            $updated = preg_replace_callback(
                $pattern,
                static function ($matches) use ($insert) {
                    return $matches[1] . $insert;
                },
                $content,
                1,
                $count
            );

            if ($updated === null || $count !== 1) {
                throw new \RuntimeException('No se pudo integrar Serviceaudio en plantilla admin: ' . $label);
            }

            $content = $updated;
        };

        if (strpos($content, $markers[0]) === false) {
            $replace(
                '~(^\{% block js %\}\s*$)~m',
                "\n{{ render_widgets('admin.order.new.product') }}",
                'registro del widget'
            );
        }

        if (strpos($content, $markers[1]) === false) {
            $replace(
                  '~(^[ \t]*.*\.join\(\x27\x27\) : \x27\x27\}[ \t]*$)~m',
                "\n                    \${(window.ClientFenceOrderProductWidgets || []).map(w => w.matches(p) ? w.render(it, p, render) : '').join('')}",
                'renderizado del importador'
            );
        }

        if (strpos($content, $markers[2]) === false) {
            $replace(
                '~(^[ \t]*)(?=return item;\s*$)~m',
                "\n            (window.ClientFenceOrderProductWidgets || []).forEach(w => {\n                if (w.matches(p)) w.serialize(it, p, item.config);\n            });",
                'serialización del importador'
            );
        }

        if (strpos($content, $markers[3]) === false) {
            $replace(
                '~(^[ \t]*const f = e\.target\.dataset\.f;\s*$)~m',
                "\n        const widgets = window.ClientFenceOrderProductWidgets || [];\n        for (const w of widgets) {\n            if (w.matches(product(it.productId)) && w.handleInput(e, it, product(it.productId), render)) return;\n        }",
                'eventos input'
            );
        }

        if (strpos($content, $markers[4]) === false) {
            $replace(
                '~(if \(f === \'productId\'\) \{\s*\n[ \t]*const p = product\(it\.productId\);\s*)~',
                "(window.ClientFenceOrderProductWidgets || []).forEach(w => w.productChanged(it));\n            ",
                'cambio de producto'
            );
        }

        if (strpos($content, $markers[5]) === false) {
            $replace(
                '~(form\.addEventListener\(\'click\', \(e\) => \{\s*\n[ \t]*const b = e\.target\.closest\(\'button\'\);\s*\n[ \t]*const card = b\?\.closest\(\'\.cf-order-item\'\);\s*\n[ \t]*if \(!card\) return;\s*\n[ \t]*const key = Number\(card\.dataset\.key\);\s*)~',
                "\n        const it = state.products.find((x) => x.key === key);\n        if (it) {\n            const p = product(it.productId);\n            for (const w of (window.ClientFenceOrderProductWidgets || [])) {\n                if (w.matches(p) && w.handleClick(e, it, p, render)) return;\n            }\n        }\n",
                'eventos click'
            );
        }

        foreach ($markers as $marker) {
            if (strpos($content, $marker) === false) {
                throw new \RuntimeException('La integración de Serviceaudio quedó incompleta: ' . $marker);
            }
        }

        $backup = $path . '.bak_serviceaudio_import_' . date('Ymd_His');
        if (!copy($path, $backup)) {
            throw new \RuntimeException('No se pudo crear el respaldo de la plantilla admin.');
        }

        $tmp = $path . '.tmp_' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $content, LOCK_EX) === false || !rename($tmp, $path)) {
            @unlink($tmp);
            throw new \RuntimeException('No se pudo guardar la plantilla admin.');
        }

        return true;
    }

    public function upgrade($fromVersion): void
    {
    }

    public function getServiceName(): string
    {
        return 'Streaming de audio';
    }

    public function getWidgets(): array
    {
        return [
            [
                'slot' => 'admin.order.new.product',
                'template' => 'mod_serviceaudio_order_product_import',
                'priority' => 10,
            ],
            [
                'slot' => 'admin.theme.footer.start',
                'template' => 'mod_serviceaudio_delete_remote_option_global',
                'priority' => 10,
            ],
        ];
    }


    /**
     * Identifica las órdenes de audio de una factura recién pagada.
     * Se ejecuta antes de que ClientFence procese las tareas de sus ítems.
     */
    public static function onAfterAdminInvoicePaymentReceived(\ClientFence\Event $event): void
    {
        $di = $event->getDi();
        $invoiceId = (int) ($event->getParameters()['id'] ?? 0);

        if ($di === null || $invoiceId <= 0) {
            return;
        }

        $items = $di['db']->find('InvoiceItem', 'invoice_id = ?', [$invoiceId]) ?: [];

        foreach ($items as $item) {
            if (!($item instanceof \Model_InvoiceItem)) {
                continue;
            }

            if (
                $item->type != \Model_InvoiceItem::TYPE_ORDER
                || $item->task != \Model_InvoiceItem::TASK_ACTIVATE
            ) {
                continue;
            }

            $orderId = (int) $item->rel_id;
            if ($orderId <= 0) {
                continue;
            }

            $order = $di['db']->load('ClientOrder', $orderId);
            if (
                $order instanceof \Model_ClientOrder
                && $order->service_type === 'audio'
            ) {
                self::$invoicePaidAudioOrders[$orderId] = true;
            }
        }
    }

    /**
     * Para órdenes de audio identificadas en la factura pagada, separa
     * la entidad Doctrine anterior antes de la activación desde RedBean.
     * El evento posterior podrá así recuperar la orden con el servicio nuevo.
     */
    public static function onBeforeAdminOrderActivate(\ClientFence\Event $event): void
    {
        $orderId = (int) ($event->getParameters()['id'] ?? 0);

        if ($orderId <= 0 || !isset(self::$invoicePaidAudioOrders[$orderId])) {
            return;
        }

        unset(self::$invoicePaidAudioOrders[$orderId]);

        $di = $event->getDi();
        if ($di === null) {
            return;
        }

        $entity = $di['em']->getRepository(
            \ClientFence\Mod\Order\Entity\Order::class
        )->find($orderId);

        if ($entity instanceof \ClientFence\Mod\Order\Entity\Order) {
            $di['em']->detach($entity);
        }
    }

    /**
     * Cancela SonicPanel antes de eliminar una orden de audio,
     * únicamente cuando el administrador marcó la casilla.
     */
    public static function onBeforeAdminOrderDelete(\ClientFence\Event $event): void
    {
        $di = $event->getDi();
        if ($di === null) {
            throw new \RuntimeException('No se pudo obtener el contenedor de ClientFence.');
        }

        $params = $event->getParameters();
        $orderId = (int) ($params['id'] ?? 0);
        if ($orderId <= 0) {
            return;
        }

        $order = $di['db']->load('ClientOrder', $orderId);
        if (!$order || $order->service_type !== 'audio') {
            return;
        }

        $request = $di['request'];

        // La opción puede llegar como formulario tradicional o como JSON por AJAX.
        $deleteRemoteValue = $params['delete_remote_audio']
            ?? $request->request->get('delete_remote_audio');

        if ($deleteRemoteValue === null) {
            $content = $request->getContent();

            if (is_string($content) && $content !== '') {
                $json = json_decode($content, true);

                if (
                    is_array($json)
                    && array_key_exists('delete_remote_audio', $json)
                ) {
                    $deleteRemoteValue = $json['delete_remote_audio'];
                }
            }
        }

        // La casilla del módulo aparece marcada por defecto.
        if ($deleteRemoteValue === null) {
            $deleteRemoteValue = true;
        }

        $deleteRemote = \ClientFence\Tools::normalizeBoolean(
            $deleteRemoteValue
        );
        if (!$deleteRemote) {
            return;
        }

        $service = $di['mod_service']('order')->getOrderService($order);
        if (!$service instanceof \RedBeanPHP\OODBBean) {
            throw new \RuntimeException(
                'No se encontró el servicio de audio. No se eliminó la orden.'
            );
        }

        $audioModule = $di['mod_service']('serviceaudio');
        [$manager, $account] = $audioModule->_getAM($service);
        $manager->cancelAccount($account);
    }

    public function generateOrderTitle(array $data): string
    {
        return $data['title'] ?? 'Streaming de audio';
    }

    /**
     * Envía al cliente los datos de conexión de su servicio de streaming.
     *
     * No incluye la contraseña del panel administrativo de SonicPanel.
     */
    public function sendConnectionDataEmail(
        \Model_ClientOrder $order,
        \RedBeanPHP\OODBBean $service
    ): bool {
        $emailService = $this->di['mod_service']('email');

        $serviceData = $this->toApiArray($service);

        $emailService->sendTemplate([
            'code' => 'mod_serviceaudio_connection_data',
            'to_client' => $service->client_id,
            'service' => $serviceData,
            'order' => [
                'id' => $order->id,
                'title' => $order->title,
            ],
        ]);

        return true;
    }

    /**
     * Configuración que el cliente puede modificar al realizar la orden.
     *
     * El servidor y el paquete de SonicPanel son controlados por el producto.
     */
    public function clientSettableConfigKeys(): array
    {
        return ['period'];
    }

    /**
     * Adjunta a la orden la configuración administrativa guardada en el producto.
     */
    public function attachOrderConfig(\ClientFence\Mod\Product\Entity\Product $product, array $data): array
    {
        $productConfig = json_decode($product->getConfig() ?? '', true) ?? [];

        return array_merge($productConfig, $data);
    }

    /**
     * Valida la configuración del producto.
     *
     * La configuración actual utiliza:
     * - server_id
     * - package
     */
    public function validateOrderData(array &$data, $product = null): void
    {
        if (empty($data['server_id'])) {
            throw new InformationException(
                'Debe seleccionar un servidor de streaming.'
            );
        }

        if (empty($data['package'])) {
            throw new InformationException(
                'Debe seleccionar un paquete de SonicPanel.'
            );
        }
    }

    /**
     * Crea el servicio interno asociado a la orden.
     */
    /**
     * FOSSBilling custom-service entry point.
     *
     * Audio is a custom service type, so Order\Service calls create()
     * instead of action_create().
     */
    public function create(\Model_ClientOrder $order, $service = null): \Model_ServiceAudio
    {
        return $this->action_create($order);
    }
    public function action_create(\Model_ClientOrder $order): \Model_ServiceAudio
    {
        $orderService = $this->di['mod_service']('order');
        $config = $orderService->getConfig($order);

        $this->validateOrderData($config);

        $server = $this->di['db']->getExistingModelById(
            'ServiceHostingServer',
            $config['server_id'],
            'Servidor de streaming no encontrado'
        );

        if ((string) $server->manager !== 'SonicPanel') {
            throw new InformationException(
                'El servidor seleccionado no utiliza SonicPanel.'
            );
        }

        $package = trim((string) $config['package']);

        if ($package === '') {
            throw new InformationException(
                'El paquete de SonicPanel no puede estar vacío.'
            );
        }

        require_once __DIR__ . '/Model/ServiceAudio.php';
        $model = $this->di['db']->dispense('ServiceAudio');

        $model->client_id = $order->client_id;
        $model->service_audio_server_id = $server->id;

        // Paquete real existente en SonicPanel.
        $model->sonicpanel_package = $package;
        $model->package = $package;

        // Guardamos una copia de las características comerciales
        // del producto para que los servicios existentes no cambien
        // si posteriormente se modifica el producto.
        $model->plan_name = trim((string) ($config['plan_name'] ?? $order->title ?? 'Streaming de audio'));
        $model->listeners = trim((string) ($config['listeners'] ?? ''));
        $model->bitrate = trim((string) ($config['bitrate'] ?? ''));
        $model->autodj = trim((string) ($config['autodj'] ?? ''));
        $model->storage = trim((string) ($config['storage'] ?? ''));
        $model->stream_url = trim((string) ($config['stream_url'] ?? ''));


        $isImport = !empty($config['serviceaudio_import_existing']) || !empty($config['import']);

        if ($isImport) {
            $username = trim((string) ($config['username'] ?? ''));
            if ($username === '') {
                throw new InformationException('Debe seleccionar una radio existente.');
            }

            $duplicates = $this->di['db']->getAll(
                'SELECT id FROM service_audio
                 WHERE service_audio_server_id = :server_id
                   AND username = :username
                 LIMIT 1',
                [
                    ':server_id' => (int) $server->id,
                    ':username' => $username,
                ]
            );
            if (!empty($duplicates)) {
                throw new InformationException('Esta radio ya está vinculada a un servicio de ClientFence.');
            }

            // Primero identificamos la radio exacta en el listado de SonicPanel.
            // Esta consulta es exclusivamente de lectura.
            $allRadios = $this->getSonicPanelRadios($server);

            $findRadio = function ($node) use (&$findRadio, $username) {
                if (!is_array($node)) {
                    return null;
                }
                if (isset($node['username']) && is_scalar($node['username'])
                    && trim((string) $node['username']) === $username) {
                    return $node;
                }
                foreach ($node as $value) {
                    if (is_array($value)) {
                        $found = $findRadio($value);
                        if ($found !== null) {
                            return $found;
                        }
                    }
                }
                return null;
            };

            $radio = $findRadio($allRadios);
            if ($radio === null) {
                throw new InformationException(
                    'No se encontró esta radio en el listado actual de SonicPanel. No se importó.'
                );
            }

            $remotePackage = trim((string) (
                $radio['package'] ?? $radio['plan'] ?? $radio['rad_package'] ?? ''
            ));
            if ($remotePackage === '') {
                throw new InformationException(
                    'SonicPanel no informó el paquete técnico de esta radio. No se importó.'
                );
            }
            if (strcasecmp($remotePackage, $package) !== 0) {
                throw new InformationException(
                    'El paquete de la radio no coincide con el paquete técnico del plan comercial.'
                );
            }

            // get_radio se consulta aparte únicamente para obtener la contraseña
            // de streaming. Nunca se importa radminpass ni la clave administrativa.
            $remote = $this->getSonicPanelRadio($server, $username);
            $findStreamPassword = function ($node) use (&$findStreamPassword) {
                if (!is_array($node)) {
                    return '';
                }
                foreach (['rpass', 'stream_password'] as $key) {
                    if (isset($node[$key]) && is_scalar($node[$key])) {
                        return (string) $node[$key];
                    }
                }
                foreach ($node as $value) {
                    if (is_array($value)) {
                        $found = $findStreamPassword($value);
                        if ($found !== '') {
                            return $found;
                        }
                    }
                }
                return '';
            };

            $streamPassword = $findStreamPassword($remote);
            $model->username = $username;
            $model->port = (int) ($radio['port'] ?? $radio['dj_port'] ?? 0);

            // Se conserva la contraseña de streaming obtenida desde get_radio.
            // Nunca se importa radminpass ni la clave administrativa.
            $model->pass = $streamPassword;
            $model->stream_password = $streamPassword;
            $model->status = 'active';
        } else {
            $model->status = 'pending';
        }

        $model->ip = $server->ip;
        $model->hostname = $server->hostname;

        $model->created_at = date('Y-m-d H:i:s');
        $model->updated_at = date('Y-m-d H:i:s');

        $this->di['db']->store($model);

        return $model;
    }

    /**
     * Activa/provisiona la cuenta en SonicPanel.
     */
    /**
     * FOSSBilling custom-service entry point.
     *
     * Audio is a custom service type, so Order\Service calls activate()
     * and passes the service bean directly.
     */
    public function activate(\Model_ClientOrder $order, $service = null): array
    {
        if ($service === null) {
            $service = $this->di['db']->load('service_audio', $order->service_id);
        }

        if (!$service) {
            throw new Exception(
                'La orden :id no tiene un servicio de streaming de audio.',
                [':id' => $order->id]
            );
        }

        return $this->activateSonicPanel($order, $service);
    }
    public function action_activate(\Model_ClientOrder $order): array
    {
        $orderService = $this->di['mod_service']('order');
        $model = $orderService->getOrderService($order);

        if (!$model) {
            throw new Exception(
                'La orden :id no tiene un servicio de streaming de audio.',
                [':id' => $order->id]
            );
        }

        return $this->activateSonicPanel($order, $model);
    }
    public function changeAccountPackage(
        \Model_ClientOrder $order,
        \RedBeanPHP\OODBBean $model,
        string $package
    ): bool {
        $package = trim($package);

        if ($package === '') {
            throw new InformationException(
                'El paquete de SonicPanel no puede estar vacío.'
            );
        }

        if ($this->_performOnService($order)) {
            [$manager, $account] = $this->_getAM($model);

            $serverPackage = new \Server_Package();
            $serverPackage
                ->setName($package)
                ->setCustomValues([
                    'sonicpanel_package' => $package,
                ]);

            $manager->changeAccountPackage($account, $serverPackage);
        }

        $model->sonicpanel_package = $package;
        $model->package = $package;
        $model->updated_at = date('Y-m-d H:i:s');

        $this->di['db']->store($model);

        $this->di['logger']->info(
            'Changed SonicPanel package of streaming account #%s',
            $model->id
        );

        return true;
    }

    /**
     * Change the commercial FOSSBilling plan and synchronize
     * the real SonicPanel package and commercial characteristics.
     */
    public function changeAccountPlan(
        \Model_ClientOrder $order,
        \RedBeanPHP\OODBBean $model,
        $product
    ): bool {
        if (!$product) {
            throw new InformationException(
                'El plan comercial seleccionado no existe.'
            );
        }

        if ((string) $product->getType() !== 'audio') {
            throw new InformationException(
                'El producto seleccionado no es un plan de streaming de audio.'
            );
        }

        $config = json_decode(
            (string) $product->getConfig(),
            true
        ) ?: [];

        $serverId = (int) ($config['server_id'] ?? 0);
        $serviceServerId = (int) $model->service_audio_server_id;

        if ($serverId <= 0 || $serverId !== $serviceServerId) {
            throw new InformationException(
                'El plan seleccionado no pertenece al servidor de streaming de este servicio.'
            );
        }

        $package = trim((string) ($config['package'] ?? ''));

        if ($package === '') {
            throw new InformationException(
                'El plan comercial seleccionado no tiene un paquete SonicPanel configurado.'
            );
        }

        if (!$this->_performOnService($order)) {
            throw new InformationException(
                'El servicio de streaming no está disponible para cambiar de plan.'
            );
        }

        // Primero cambia el paquete real en SonicPanel.
        $this->changeAccountPackage(
            $order,
            $model,
            $package
        );

        // Después sincroniza las características comerciales.
        $model->plan_name = trim(
            (string) ($config['plan_name'] ?? $product->getTitle())
        );
        $model->listeners = trim(
            (string) ($config['listeners'] ?? '')
        );
        $model->bitrate = trim(
            (string) ($config['bitrate'] ?? '')
        );
        $model->autodj = trim(
            (string) ($config['autodj'] ?? '')
        );
        $model->storage = trim(
            (string) ($config['storage'] ?? '')
        );
        $model->sonicpanel_package = $package;
        $model->package = $package;
        $model->updated_at = date('Y-m-d H:i:s');

        $this->di['db']->store($model);

        $this->di['logger']->info(
            'Changed commercial streaming plan of service #%s to product #%s',
            $model->id,
            $product->getId()
        );

        return true;
    }

    /**
     * Provision the real account in SonicPanel.
     *
     * This accepts the RedBean bean returned by the custom-service
     * loader as well as the Model_ServiceAudio instance created during
     * the initial service creation.
     */
    private function activateSonicPanel(\Model_ClientOrder $modelOrder, $service): array
    {
        $orderService = $this->di['mod_service']('order');
        $config = $orderService->getConfig($modelOrder);

        $server = $this->di['db']->getExistingModelById(
            'ServiceHostingServer',
            $service->service_audio_server_id,
            'Servidor de streaming no encontrado'
        );

        if ((string) $server->manager !== 'SonicPanel') {
            throw new InformationException(
                'El servidor configurado no utiliza SonicPanel.'
            );
        }

        $manager = $this->getServerManager($server);

        $alreadyProvisioned = trim((string) $service->username) !== '';

        if ($alreadyProvisioned) {
            $username = trim((string) $service->username);
            $password = '';
        } else {
            $password = $this->di['tools']->generatePassword(
                $manager->getPasswordLength(),
                true
            );

            if (!empty($config['password'])) {
                $password = (string) $config['password'];
            }

            if (!empty($config['username'])) {
                $username = trim((string) $config['username']);
            } else {
                $username = $manager->generateUsername(
                    'radio' . $modelOrder->id
                );
            }

            if ($username === '') {
                throw new InformationException(
                    'No fue posible generar el nombre de usuario de SonicPanel.'
                );
            }

            if ($password === '') {
                throw new InformationException(
                    'No fue posible generar la contraseña de SonicPanel.'
                );
            }

            $client = $this->di['db']->getExistingModelById(
                'Client',
                $service->client_id,
                'Cliente no encontrado'
            );

            $serverClient = new \Server_Client();
            $serverClient
                ->setEmail($client->email)
                ->setFirstName($client->first_name)
                ->setLastName($client->last_name)
                ->setFullName($client->getFullName())
                ->setCompany($client->company)
                ->setStreet($client->address_1)
                ->setZip($client->postcode)
                ->setCity($client->city)
                ->setState($client->state)
                ->setCountry($client->country)
                ->setTelephone($client->phone);

            $serverPackage = new \Server_Package();
            $serverPackage
                ->setName((string) $service->sonicpanel_package)
                ->setCustomValues([
                    'sonicpanel_package' => (string) $service->sonicpanel_package,
                ]);

            $account = new \Server_Account();
            $account
                ->setClient($serverClient)
                ->setPackage($serverPackage)
                ->setUsername($username)
                ->setPassword($password)
                ->setDomain($username)
                ->setIp($server->ip)
                ->setNs1($server->ns1)
                ->setNs2($server->ns2)
                ->setNs3($server->ns3)
                ->setNs4($server->ns4);

            if (!$manager->createAccount($account)) {
                throw new Exception(
                    'SonicPanel no pudo crear la cuenta de streaming.'
                );
            }

            $response = $manager->getLastResponse();
            $service->port = trim((string) ($response['port'] ?? ''));
            $service->username = $username;
            $returnedPanelPassword = trim((string) ($response['panel_pass'] ?? ''));
            $service->panel_password = $returnedPanelPassword !== ''
                ? $returnedPanelPassword
                : $password;
            $service->stream_password = $password;
            $service->pass = null;
        }

        $service->username = $username;
        $service->status = 'active';
        $service->ip = $server->ip;
        $service->hostname = $server->hostname;

        // Generar automáticamente la URL pública del stream.
        if (
            trim((string) $service->hostname) !== ''
            && trim((string) $service->port) !== ''
        ) {
            $service->stream_url =
                'https://' . trim((string) $service->hostname)
                . ':' . trim((string) $service->port) . '/stream';
        }

        $service->updated_at = date('Y-m-d H:i:s');

        $this->di['db']->store($service);

        return [
            'username' => $username,
        ];
    }

    public function action_renew(\Model_ClientOrder $order): bool
    {
        $orderService = $this->di['mod_service']('order');
        $model = $orderService->getOrderService($order);

        if (!$model instanceof \RedBeanPHP\OODBBean) {
            throw new Exception(
                'La orden :id no tiene un servicio de streaming de audio.',
                [':id' => $order->id]
            );
        }

        $model->updated_at = date('Y-m-d H:i:s');
        $this->di['db']->store($model);

        return true;
    }

    /**
     * Hook usado por FOSSBilling para servicios no incorporados.
     */
    public function suspend(\Model_ClientOrder $order, $service = null): bool
    {
        return $this->action_suspend($order);
    }

    /**
     * Hook usado por FOSSBilling para reactivar servicios no incorporados.
     */
    public function unsuspend(\Model_ClientOrder $order, $service = null): bool
    {
        return $this->action_unsuspend($order);
    }

    /**
     * ClientFence invoca directamente cancel() en servicios de extensión.
     */
    public function cancel(\Model_ClientOrder $order, $service = null): bool
    {
        return $this->action_cancel($order);
    }

    /**
     * ClientFence invoca directamente uncancel() al revertir una cancelación.
     */
    public function uncancel(\Model_ClientOrder $order, $service = null): bool
    {
        return $this->action_uncancel($order);
    }

    public function action_suspend(\Model_ClientOrder $order): bool
    {
        file_put_contents(
            '/tmp/serviceaudio_suspend_hook.log',
            date('Y-m-d H:i:s') . ' ACTION_SUSPEND order=' . $order->id . ' status=' . $order->status . PHP_EOL,
            FILE_APPEND
        );
        $orderService = $this->di['mod_service']('order');
        $model = $orderService->getOrderService($order);

        if (!$model instanceof \RedBeanPHP\OODBBean) {
            throw new Exception(
                'La orden :id no tiene un servicio de streaming de audio.',
                [':id' => $order->id]
            );
        }

        [$manager, $account] = $this->_getAM($model);

        $manager->suspendAccount($account);

        $model->status = 'suspended';
        $model->updated_at = date('Y-m-d H:i:s');

        $this->di['db']->store($model);

        return true;
    }

    public function action_unsuspend(\Model_ClientOrder $order): bool
    {
        $orderService = $this->di['mod_service']('order');
        $model = $orderService->getOrderService($order);

        if (!$model instanceof \RedBeanPHP\OODBBean) {
            throw new Exception(
                'La orden :id no tiene un servicio de streaming de audio.',
                [':id' => $order->id]
            );
        }

        [$manager, $account] = $this->_getAM($model);

        $manager->unsuspendAccount($account);

        $model->status = 'active';
        $model->updated_at = date('Y-m-d H:i:s');

        $this->di['db']->store($model);

        return true;
    }

    public function action_cancel(\Model_ClientOrder $order): bool
    {
        $orderService = $this->di['mod_service']('order');
        $model = $orderService->getOrderService($order);

        if (!$model instanceof \RedBeanPHP\OODBBean) {
            throw new Exception(
                'La orden :id no tiene un servicio de streaming de audio.',
                [':id' => $order->id]
            );
        }

        /*
         * Cancelar en FOSSBilling no elimina automáticamente la cuenta
         * del servidor. La baja definitiva queda para delete/terminate.
         */
        $model->status = 'cancelled';
        $model->updated_at = date('Y-m-d H:i:s');

        $this->di['db']->store($model);

        return true;
    }

    public function action_uncancel(\Model_ClientOrder $order): bool
    {
        $orderService = $this->di['mod_service']('order');
        $model = $orderService->getOrderService($order);

        if (!$model instanceof \RedBeanPHP\OODBBean) {
            throw new Exception(
                'La orden :id no tiene un servicio de streaming de audio.',
                [':id' => $order->id]
            );
        }

        $model->status = 'active';
        $model->updated_at = date('Y-m-d H:i:s');

        $this->di['db']->store($model);

        return true;
    }

    public function delete(
        \Model_ClientOrder $order,
        $service = null,
        array $options = []
    ): bool {
        if ($service instanceof \RedBeanPHP\OODBBean) {
            $deleteRemote = $options['delete_remote_audio'] ?? false;

            if ($deleteRemote && trim((string) $service->username) !== '') {
                [$manager, $account] = $this->_getAM($service);

                // Si SonicPanel falla, se conserva el registro local para poder reintentar.
                $manager->cancelAccount($account);
            }

            $this->di['db']->trash($service);
        }

        return true;
    }

    public function action_delete(\Model_ClientOrder $order, array $options = []): bool
    {
        $orderService = $this->di['mod_service']('order');
        $model = $orderService->getOrderService($order);

        if (!$model instanceof \RedBeanPHP\OODBBean) {
            throw new Exception(
                'La orden :id no tiene un servicio de streaming de audio.',
                [':id' => $order->id]
            );
        }

        return $this->delete($order, $model, $options);
    }

    /**
     * Construye el Server Manager de FOSSBilling para el servidor.
     */
    public function getServerManager(\Model_ServiceHostingServer $model)
    {
        if (empty($model->manager)) {
            throw new Exception(
                'El servidor no tiene configurado un manager válido.'
            );
        }

        $config = [];

        $config['ip'] = $model->ip;
        $config['host'] = $model->hostname;
        $config['port'] = Tools::normalizePort($model->port);
        $config['config'] = json_decode(
            $model->config ?? '',
            true
        ) ?? [];
        $config['secure'] = $model->secure;
        $config['username'] = \ClientFence\Mod\Servicehosting\ServerSecrets::open($this->di, $model->username);
        $config['password'] = \ClientFence\Mod\Servicehosting\ServerSecrets::open($this->di, $model->password);
        $config['accesshash'] = \ClientFence\Mod\Servicehosting\ServerSecrets::open($this->di, $model->accesshash);
        $config['passwordLength'] = $model->passwordLength;

        $manager = $this->di['server_manager'](
            $model->manager,
            $config
        );

        if (!$manager instanceof \Server_Manager) {
            throw new Exception(
                'El manager :adapter no es válido.',
                [':adapter' => $model->manager]
            );
        }

        return $manager;
    }

    /**
     * Determina si una acción debe ejecutarse realmente en SonicPanel.
     *
     * Replica el comportamiento del módulo Hosting de FOSSBilling.
     */
    private function _performOnService(\Model_ClientOrder $order): bool
    {
        $badStatus = [
            \Model_ClientOrder::STATUS_FAILED_SETUP,
            \Model_ClientOrder::STATUS_PENDING_SETUP,
            \Model_ClientOrder::STATUS_SUSPENDED,
            \Model_ClientOrder::STATUS_CANCELED,
        ];

        if (in_array($order->status, $badStatus, true)) {
            return false;
        }

        if (
            $order->expires_at !== null
            && strtotime((string) $order->expires_at) <= time()
        ) {
            return false;
        }

        return true;
    }

    /**
     * Construye el Server_Account utilizado por SonicPanel.
     */
    public function _getAM(\RedBeanPHP\OODBBean $model): array
    {
        $server = $this->di['db']->getExistingModelById(
            'ServiceHostingServer',
            $model->service_audio_server_id,
            'Servidor de streaming no encontrado'
        );

        $client = $this->di['db']->getExistingModelById(
            'Client',
            $model->client_id,
            'Cliente no encontrado'
        );

        $serverClient = new \Server_Client();

        $serverClient
            ->setEmail($client->email)
            ->setFirstName($client->first_name)
            ->setLastName($client->last_name)
            ->setFullName($client->getFullName())
            ->setCompany($client->company)
            ->setStreet($client->address_1)
            ->setZip($client->postcode)
            ->setCity($client->city)
            ->setState($client->state)
            ->setCountry($client->country)
            ->setTelephone($client->phone);

        $serverPackage = new \Server_Package();

        $serverPackage
            ->setName((string) $model->sonicpanel_package)
            ->setCustomValues([
                'sonicpanel_package' => (string) $model->sonicpanel_package,
            ]);

        $account = new \Server_Account();

        $account
            ->setClient($serverClient)
            ->setPackage($serverPackage)
            ->setUsername((string) $model->username)
            ->setPassword((string) $model->pass)
            ->setDomain((string) $model->username)
            ->setIp($server->ip)
            ->setNs1($server->ns1)
            ->setNs2($server->ns2)
            ->setNs3($server->ns3)
            ->setNs4($server->ns4);

        $manager = $this->getServerManager($server);

        return [$manager, $account];
    }

    /**
     * Devuelve los paquetes reales existentes en SonicPanel.
     */
    public function getSonicPanelPackages(
        \Model_ServiceHostingServer $server
    ): array {
        if ((string) $server->manager !== 'SonicPanel') {
            throw new InformationException(
                'El servidor no utiliza SonicPanel.'
            );
        }

        $manager = $this->getServerManager($server);

        return $manager->getPackages();
    }

    /**
     * Devuelve las radios existentes en SonicPanel.
     * Operación exclusivamente de lectura.
     */
    public function getSonicPanelRadios(
        \Model_ServiceHostingServer $server
    ): array {
        if ((string) $server->manager !== 'SonicPanel') {
            throw new InformationException(
                'El servidor no utiliza SonicPanel.'
            );
        }

        $manager = $this->getServerManager($server);

        if (!method_exists($manager, 'getAllRadios')) {
            throw new InformationException(
                'El manager SonicPanel no admite consultar radios.'
            );
        }

        return $manager->getAllRadios();
    }

    /**
     * Devuelve los detalles de una radio existente.
     * Operación exclusivamente de lectura.
     */
    public function getSonicPanelRadio(
        \Model_ServiceHostingServer $server,
        string $username
    ): array {
        if ((string) $server->manager !== 'SonicPanel') {
            throw new InformationException(
                'El servidor no utiliza SonicPanel.'
            );
        }

        $username = trim($username);

        if ($username === '') {
            throw new InformationException(
                'Debe indicar el usuario de la radio.'
            );
        }

        $manager = $this->getServerManager($server);

        if (!method_exists($manager, 'getRadio')) {
            throw new InformationException(
                'El manager SonicPanel no admite consultar radios.'
            );
        }

        return $manager->getRadio($username);
    }

    /**
     * Genera la URL para acceder al panel de streaming.
     *
     * Si SonicPanel incorpora SSO en el manager, esta función queda
     * preparada para utilizarlo. Actualmente el manager devuelve
     * la URL base del panel.
     */
    public function generateLoginUrl(\RedBeanPHP\OODBBean $model): string
    {
        [$manager, $account] = $this->_getAM($model);

        return $manager->getLoginUrl($account);
    }

    /**
     * Datos del servicio para APIs/client area.
     */

    /**
     * Guarda la contraseña real de transmisión de radio.
     */
    public function saveStreamPassword(
        \Model_ClientOrder $order,
        \RedBeanPHP\OODBBean $model,
        string $password
    ): bool {
        $model->stream_password = trim($password);
        $model->updated_at = date('Y-m-d H:i:s');

        $this->di['db']->store($model);

        return true;
    }

    /**
     * Cambia la contraseña real de inicio de sesión de SonicPanel
     * y solamente después de confirmarlo guarda el valor local.
     */
    public function changePanelPassword(
        \Model_ClientOrder $order,
        \RedBeanPHP\OODBBean $model,
        string $newPassword
    ): bool {
        $newPassword = trim($newPassword);

        if ($newPassword === '') {
            throw new InformationException(
                'La nueva contraseña del panel no puede estar vacía.'
            );
        }

        if (trim((string) $model->username) === '') {
            throw new InformationException(
                'La cuenta no tiene usuario de SonicPanel.'
            );
        }

        [$manager, $account] = $this->_getAM($model);

        $manager->changeAccountPassword($account, $newPassword);

        $response = $manager->getLastResponse();
        $returnedPassword = trim((string) ($response['panel_pass'] ?? ''));

        $model->panel_password = $returnedPassword !== ''
            ? $returnedPassword
            : $newPassword;
        $model->updated_at = date('Y-m-d H:i:s');

        $this->di['db']->store($model);

        $this->di['logger']->info(
            'Changed SonicPanel login password of streaming account #%s',
            $model->id
        );

        return true;
    }
    public function toApiArray(
        \RedBeanPHP\OODBBean $model,
        $deep = false,
        $identity = null
    ): array {
        $server = $this->di['db']->getExistingModelById(
            'ServiceHostingServer',
            $model->service_audio_server_id,
            'Servidor de streaming no encontrado'
        );

        return [
            'id' => $model->id,
            'status' => $model->status,

            // Características comerciales guardadas al crear el servicio.
            'plan_name' => $model->plan_name,
            'listeners' => $model->listeners,
            'bitrate' => $model->bitrate,
            'autodj' => $model->autodj,
            'storage' => $model->storage,
            'stream_url' => $model->stream_url,

            // Datos reales de SonicPanel.
            'username' => $model->username,
            'stream_password' => $model->stream_password,
            'package' => $model->sonicpanel_package,
            'ip' => $model->ip,
            'hostname' => $model->hostname,
            'port' => $model->port,

            'server' => [
                'id' => $server->id,
                'name' => $server->name,
                'hostname' => $server->hostname,
                'ip' => $server->ip,
            ],

            'login_url' => $this->generateLoginUrl($model),
        ];
    }
}
