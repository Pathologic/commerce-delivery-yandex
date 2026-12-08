<?php

namespace Pathologic\Yadelivery;

use DLTemplate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

class Plugin
{
    public function OnLoadSettings($params)
    {
        $apikey = $params['config']['yandex::token'] = $params['token'];
        $warehouse = $params['config']['yandex::shipment_point'] = $params['shipment_point'];
        Route::prefix('commerce/delivery/yandex')->group(function () use ($params, $apikey, $warehouse)
        {
            Route::post('points', function(Request $request) use ($apikey) {
                $api = new Api($apikey);
                $viewport = request('viewport') ?? [];
                if(!empty($viewport) && is_array($viewport)) {
                    $points = $api->getPoints($viewport);

                    return $points;
                }

                return [];
            });
            Route::post('select', function(Request $request) use ($apikey, $warehouse, $params) {
                evo()->invokeEvent('OnWebPageInit');
                $api = new Api($apikey);
                $api->setShipmentPont($warehouse);
                $point = request('id');
                if(is_scalar($point) && $point !== '') {
                    $result = $api->getDelivery($params['cart'], $point);
                    if ($result) {
                        return ['status' => true, 'data' => $result];
                    }
                }

                return ['status' => false];
            });
        });
    }

    public function OnRegisterDelivery($params)
    {
        $pointId = $_SESSION['ya_delivery']['id'] ?? '';
        $address = $_SESSION['ya_delivery']['address'] ?? '';
        $price = $_SESSION['ya_delivery']['price'] ?? 0;
        $data = DLTemplate::getInstance(evo())->parseChunk($params['data_markup'],
            ['address' => $address, 'price' => $price, 'class' => empty($address) ? 'hide' : '']);
        $processor = ci()->commerce->loadProcessor();
        $current = $processor->getCurrentDelivery() == 'ya_delivery';
        $params['rows']['ya_delivery'] = [
            'title'  => $params['title'],
            'price'  => $price,
            'markup' => DLTemplate::getInstance(evo())->parseChunk($params['markup'],
                ['data' => $data, 'class' => !$current ? 'hide' : ''])
        ];
    }

    public function OnCollectSubtotals($params)
    {
        $processor = evo()->commerce->loadProcessor();
        if ($processor->isOrderStarted() && $processor->getCurrentDelivery() == 'ya_delivery' && isset($_SESSION['ya_delivery'])) {
            $price = (float) $_SESSION['ya_delivery']['price'];
            $params['rows']['ya_delivery'] = [
                'title' => $params['title'] . ' (' . $_SESSION['ya_delivery']['address'] . ')',
                'price' => $price
            ];
            $params['total'] += $price;
        }
    }

    public function OnInitializeOrderForm($params)
    {
        $params['config']['rules']['delivery_method']['ya_delivery'] = [
            'function' => function ($FormLister, $value) {
                return $value !== 'ya_delivery' || isset($_SESSION['ya_delivery']);
            },
            'message'  => 'Выберите пункт выдачи заказа'
        ];
    }

    public function OnBeforeOrderProcessing($params)
    {
        $FL = $params['FL'];
        if ($FL->getField('delivery_method') == 'ya_delivery') {
            $FL->setField('ya_delivery', $_SESSION['ya_delivery']);
        }
    }

    public function OnCartChanged()
    {
        unset($_SESSION['ya_delivery']);
    }

    public function OnManagerBeforeOrderRender($params)
    {
        if (isset($params['order']['fields']['delivery_method']) && $params['order']['fields']['delivery_method'] == 'ya_delivery') {
            $params['groups']['ya_delivery'] = [
                'title'  => 'Яндекс.Доставка - ПВЗ',
                'width'  => '50%',
                'fields' => [
                    'id'      => [
                        'title'   => 'ID',
                        'content' => function ($data) {
                            return $data['fields']['ya_delivery']['id'];
                        }
                    ],
                    'address' => [
                        'title'   => 'Адрес',
                        'content' => function ($data) {
                            return $data['fields']['ya_delivery']['address'];
                        }
                    ],
                ]
            ];
            if(isset($params['order']['fields']['ya_delivery']['order'])) {
                $params['groups']['ya_delivery']['fields']['order'] = [
                    'title' => 'Заказ на доставку',
                    'content' => function($data) {
                        return $data['fields']['ya_delivery']['order'];
                    }
                ];
            }
        }
    }

    public function OnLoadWebDocument($parans)
    {
        if (ci()->commerce->getSetting('order_page_id') == evo()->documentIdentifier) {
            evo()->regClientScript('assets/plugins/yadelivery/js/yadelivery.js',
                ['name' => 'pathologic/yadelivery', 'version' => '1.0.0']);
        }
    }

    public function OnOrderPaid($params)
    {
        if($params['fully_paid'] && isset($params['shipment_point'])) {
            $api = new Api($params['token']);
            $api->createOrder($params['order_id']);
        }
    }
}
