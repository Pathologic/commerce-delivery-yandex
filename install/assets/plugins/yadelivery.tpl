/**
 * YandexDelivery
 * 
 * Yandex Delivery plugin for Commerce 
 *
 * @category 	plugin
 * @version 	1.0.0
 * @license 	http://www.gnu.org/copyleft/gpl.html GNU Public License (GPL)
 * @author      Pathologic (m@xim.name)
 * @internal	@properties &token=Token;text; &shipment_point=Shipment Point ID;text; &title=Title;text;Яндекс Доставка &markup=Delivery Row Markup;text; &data_markup=Delivery Data Markup;text; &cart=Cart Instance;text;products
 * @internal	@events OnCartChanged,OnBeforeOrderProcessing,OnCollectSubtotals,OnManagerBeforeOrderRender,OnRegisterDelivery,OnLoadWebDocument,OnLoadSettings,OnInitializeOrderForm
 * @internal	@modx_category Commerce
 * @internal    @installset base
 */

return require MODX_BASE_PATH . 'assets/plugins/yadelivery/plugin.yadelivery.php';
