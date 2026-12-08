<?php

use Illuminate\Support\Facades\Http;
use Pathologic\Yadelivery\Api;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

define('MODX_API_MODE', true);
define('MODX_BASE_PATH', dirname(__DIR__) . '/');
define('MODX_BASE_URL', '/');
define('MODX_SITE_URL', 'https://sitename.ru/');

include_once(__DIR__ . '\..\..\..\index.php');
if (!MODX_CLI) {
    die('Run this script with console');
}
$modx->db->connect();
$modx->getSettings();

if (!Schema::hasTable('yandex_points')) {
    Schema::create('yandex_points', function (Blueprint $table) {
        $table->unsignedBigInteger('id')->default(0);
        $table->string('code', 255);
        $table->string('city_code', 255);
        $table->string('city_name', 255);
        $table->decimal('lat', 10, 7);
        $table->decimal('long', 10, 7);
        $table->text('data');
        $table->boolean('deleted')->default(0);
    });
}

$apikey = evo()->getConfig('yandex::token');
$api = new Api($apikey);
if ($points = $api->getPointsList()) {
    \DB::table('yandex_points')->update(['deleted' => 1]);
    foreach ($points as $point) {
        \DB::table('yandex_points')->upsert([
            'code'      => $point['id'],
            'city_code' => $point['address']['geoId'],
            'city_name' => $point['address']['locality'],
            'lat'       => $point['position']['latitude'],
            'long'      => $point['position']['longitude'],
            'deleted'   => 0,
            'data'      => json_encode($point)
        ], ['code'], ['lat', 'long', 'data', 'deleted']);
    }
    \DB::table('yandex_points')->where('deleted', 1)->delete();
}
exit;
