<?php

include_once(MODX_BASE_PATH . 'assets/plugins/yadelivery/src/Plugin.php');
include_once(MODX_BASE_PATH . 'assets/plugins/yadelivery/src/Api.php');
$plugin = new \Pathologic\Yadelivery\Plugin();
$event = evo()->event->name;
if(method_exists($plugin, $event)) {
    $plugin->$event(evo()->event->params);
}
