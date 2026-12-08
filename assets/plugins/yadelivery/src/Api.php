<?php

namespace Pathologic\Yadelivery;

use Exception;
use Illuminate\Support\Facades\Http;

class Api
{
    protected string $token;
    protected string $shipmentPoint;

    public function __construct($token)
    {
        $this->token = $token;
    }

    public function setShipmentPont($id)
    {
        $this->shipmentPoint = $id;
    }

    protected function pointExists($id)
    {
        return \DB::table('yandex_points')->where('code', $id)->exists();
    }

    public function getPoint($id)
    {
        $point = \DB::table('yandex_points')->where('code', $id)->value('data');

        return json_decode($point, true) ?? [];
    }

    public function getPoints($viewport)
    {
        $isValid = isset($viewport['bottomLeft']['lat'], $viewport['bottomLeft']['lon'], $viewport['topRight']['lat'], $viewport['topRight']['lon'])
            && is_numeric($viewport['bottomLeft']['lat']) && is_numeric($viewport['bottomLeft']['lon'])
            && is_numeric($viewport['topRight']['lat']) && is_numeric($viewport['topRight']['lon'])
            && $viewport['bottomLeft']['lat'] >= -90 && $viewport['bottomLeft']['lat'] <= 90
            && $viewport['bottomLeft']['lon'] >= -180 && $viewport['bottomLeft']['lon'] <= 180
            && $viewport['topRight']['lat'] >= -90 && $viewport['topRight']['lat'] <= 90
            && $viewport['topRight']['lon'] >= -180 && $viewport['topRight']['lon'] <= 180;
        if ($isValid) {
            $latMin = min($viewport['bottomLeft']['lat'], $viewport['topRight']['lat']);
            $latMax = max($viewport['bottomLeft']['lat'], $viewport['topRight']['lat']);
            $leftLon = $viewport['bottomLeft']['lon'];
            $rightLon = $viewport['topRight']['lon'];

            $query = \DB::table('yandex_points')
                ->whereBetween('lat', [$latMin, $latMax]);

            if ($leftLon > $rightLon) {
                $query->where(function ($q) use ($leftLon, $rightLon) {
                    $q->where('long', '>=', $leftLon)
                        ->orWhere('long', '<=', $rightLon);
                });
            } else {
                $query->whereBetween('long', [$leftLon, $rightLon]);
            }

            $points = $query->get();
            $out = [];
            foreach ($points as $point) {
                $out[] = json_decode($point->data, true);
            }

            return $out;
        } else {
            return false;
        }
    }

    public function getPointsList()
    {
        $url = 'https://b2b-authproxy.taxi.yandex.net/api/b2b/platform/pickup-points/list';
        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . $this->token,
            'Accept'        => 'application/json',
        ])->post($url, [
            'type' => 'pickup_point'
        ]);
        if ($response->successful()) {
            $response = $response->json();
            if (isset($response['points'])) {

                return $response['points'];
            }
        }

        return false;
    }

    public function getDelivery($cart, $point)
    {
        if (empty($this->token) || empty($this->shipmentPoint) || !$this->pointExists($point)) {
            return false;
        }
        $pointData = $this->getPoint($point);
        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . $this->token,
            'Accept'        => 'application/json',
        ])->post('https://b2b-authproxy.taxi.yandex.net/api/b2b/platform/pricing-calculator', [
            'source'       => [
                'platform_station_id' => $this->shipmentPoint,
            ],
            'destination'  => [
                'platform_station_id' => $point,
            ],
            'tariff'       => 'self_pickup', // Тариф для доставки до ПВЗ
            'total_weight' => $this->getCartWeight($cart),
        ]);
        if ($response->successful()) {
            unset($_SESSION['ya_delivery']);
            $response = $response->json();
            $_SESSION['ya_delivery'] = [
                'id'      => $point,
                'address' => $pointData['address']['region'] . ', ' . $pointData['address']['full_address'],
                'price'   => preg_replace('/[^\d.]/', '', $response['pricing_total'])
            ];

            return $_SESSION['ya_delivery'];
        }

        return false;
    }

    protected function getCartWeight($instance = 'products')
    {
        $cart = ci()->carts->getCart($instance);
        $weight = 0;
        foreach ($cart->getItems() as $item) {
            $weight += $item['count'] * $item['meta']['weight'];
        }

        return $weight;
    }

    protected function getCartAmount($instance = 'products')
    {
        $cart = ci()->carts->getCart($instance);
        $amount = 0;
        foreach ($cart->getItems() as $item) {
            $amount += $item['count'] * $item['price'];
        }

        return $amount;
    }

    public function getSortedPackages($cartItems)
    {
        $items = [];
        foreach ($cartItems as $item) {
            for ($i = 1; $i <= $item['count']; $i++) {
                $items[] = [
                    'weight_gross' => (int) $item['meta']['weight'],
                    'dx'           => (int) round($item['meta']['length'] / 10),
                    'dy'           => (int) round($item['meta']['width'] / 10),
                    'dz'           => (int) round($item['meta']['height'] / 10),
                ];
            }
        }

        return $this->createPackage($items);
    }

    protected function createPackage(array $items): array
    {
        $length = 0;
        $width = 0;
        $height = 0;
        $weight = 0;

        foreach ($items as $item) {
            $length = max($length, (int) $item['dx']);
            $width = max($width, (int) $item['dy']);
            $height += (int) $item['dz'];
            $weight += (int) $item['weight_gross'];
        }

        return [
            'dx'           => $length,
            'dy'           => $width,
            'dz'           => $height,
            'weight_gross' => $weight,
        ];
    }

    public function createOrder($orderId)
    {
        $processor = ci()->commerce->loadProcessor();
        $order = $processor->loadOrder($orderId);
        if (!$order || !isset($order['fields']['ya_delivery'])) {
            return;
        }

        $processor->getCart();
        $cart = ci()->carts->getCart('order')->getItems();
        $items = [];
        foreach ($cart as $item) {
            $items[] = [
                'article'         => $item['meta']['article'] ?? '',
                'billing_details' => [
                    'unit_price'          => (int) ($item['price'] * 100),
                    'assessed_unit_price' => (int) ($item['price'] * 100),
                ],
                'count'           => (int) $item['count'],
                'name'            => $item['name'],
                'place_barcode'   => 'YA-' . $order['id'],
            ];
        }

        $deliveryOrder = [
            'billing_info'     => [
                'payment_method' => 'already_paid'
            ],
            'destination'      => [
                'type'             => 'platform_station',
                'platform_station' => [
                    'platform_id' => $order['fields']['ya_delivery']['id']
                ]
            ],
            'info'             => [
                'operator_request_id' => $order['id']
            ],
            'last_mile_policy' => 'self_pickup',
            'recipient_info'   => [
                'first_name' => $order['name'],
                'phone'      => '+' . preg_replace('/[^\d]/', '', $order['phone']),
                'email'      => $order['email'],
            ],
            'source'           => [
                'platform_station' => [
                    'platform_id' => evo()->getConfig('yandex::shipment_point')
                ],
            ],
            'items'            => $items,
            'places'           => [
                [
                    'physical_dims' => $this->getSortedPackages($cart),
                    'barcode'       => 'YA-' . $order['id'],
                ]
            ]
        ];
        try {
            $response = Http::withToken($this->token)
                ->withHeaders([
                    'Accept-Language' => 'ru'
                ])
                ->post('https://b2b-authproxy.taxi.yandex.net/api/b2b/platform/request/create', $deliveryOrder);
            if ($response->successful()) {
                $response = $response->json();
                if (isset($response['request_id'])) {
                    $order['fields']['ya_delivery']['order'] = $response['request_id'];
                    $processor->updateOrder($order['id'], [
                        'values' => [
                            'fields' => $order['fields']
                        ]
                    ]);
                }
            } else {
                evo()->logEvent(1, 3, print_r($response->json(), true), 'Delivery Order failure');
            }
        } catch (Exception $e) {
            evo()->logEvent(1, 3, print_r($e->getMessage(), true), 'Delivery Order failure');
        };
    }
}
