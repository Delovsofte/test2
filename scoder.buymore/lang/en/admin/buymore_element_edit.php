<?
$MESS["SCODER_BUYMORE_EDIT_TAB_NAME_COMMON"] = "Parameters";
$MESS["SCODER_BUYMORE_EDIT_TAB_TITLE_COMMON"] = "General Profile Settings";
$MESS["SCODER_BUYMORE_EDIT_TITLE_ADD"] = "Profile Creation";

$MESS["SCODER_BUYMORE_EDIT_TITLE_UPDATE"] = "Editing profile with code #ID#";
$MESS["SCODER_BUYMORE_EDIT_TITLE_COPY"] = "Copy profile with code #ID#";
$MESS["SCODER_BASET_CONTEXT_EVENT_LIST"] = "Profiles List";

$MESS["SCODER_BUYMORE_ERR_SAVE"] = "Saving errors";
$MESS["ACCESS_DENIED"] = "Access denied";

$MESS["SCODER_BUYMORE_FIELD_ID"] = "ID:";
$MESS["SCODER_BUYMORE_FIELD_ACTIVE"] = "Activity:";
$MESS["SCODER_BUYMORE_FIELD_DISCOUNTS_PERIOD"] = "Period of activity:";
$MESS["SCODER_BUYMORE_EMPTY"] = "Unlimited";
$MESS["SCODER_BUYMORE_INTERVAL"] = "Interval";
$MESS["SCODER_BUYMORE_FIELD_NAME"] = "Name:";
$MESS["SCODER_BUYMORE_FIELD_SORT"] = "Sorting:";
$MESS["SCODER_BUYMORE_SITE_ID"] = "Site:";

$MESS['SCODER_BUYMORE_CONDITIONS'] = 'Discount Rules';
$MESS['SCODER_BUYMORE_SORT_PRICE'] = 'Discount Destination Type:';
$MESS["SCODER_BUYMORE_SORT_PRICE_ASC"] = "Ascending prices";
$MESS["SCODER_BUYMORE_SORT_PRICE_DESC"] = "Descending Price";
$MESS["SCODER_BUYMORE_SORT_MIN"] = "Minimize discounts";
$MESS["SCODER_BUYMORE_SORT_MAX"] = "Maximize discounts";
$MESS["SCODER_BUYMORE_SORT_ID_ASC"] = "By age id";
$MESS["SCODER_BUYMORE_SORT_ID_DESC"] = "Descending ID";
$MESS["SCODER_BUYMORE_SORT_NAME_ASC"] = "Alphabetical (A to Z)";
$MESS["SCODER_BUYMORE_SORT_NAME_DESC"] = "Alphabetical (Z to A)";

$MESS["SCODER_BUYMORE_TYPE_P"] = "percent";
$MESS["SCODER_BUYMORE_TYPE_F"] = "fixed";
$MESS["SCODER_BUYMORE_NUM"] = "No.";
$MESS["SCODER_BUYMORE_VALUE"] = "Value";
$MESS["SCODER_BUYMORE_TYPE"] = "Type";
$MESS["SCODER_BUYMORE_SET_PRICE"] = "Set price";
$MESS["SCODER_BUYMORE_QUANTITY"] = "Apply to pcs per single item line";
$MESS["SCODER_BUYMORE_MAX_COUNT"] = "Disable discount if total items in cart <= ";
$MESS["SCODER_BUYMORE_MIN_COUNT"] = "Enable discount if total items in cart >= ";
$MESS["SCODER_MORE"] = "Add more";
$MESS['SCODER_BUYMORE_COND'] = '
<b>💡 Discount parameters configuration guide:</b>
<ul style="margin-top: 5px; padding-left: 20px; list-style-type: disc;">
	<li style="margin-bottom: 7px;"><b>Value</b> — discount size or a new item cost.</li>
	<li style="margin-bottom: 7px;"><b>Type</b> — determines how the benefit is calculated: as a percentage (%) or as a fixed amount in the website currency.</li>
	<li style="margin-bottom: 7px;"><b>Set price</b> — if disabled, the discount equal to the "Value" is applied to the item. If enabled, the item price in the shopping cart strictly becomes equal to this "Value" (either % or fixed, depending on the selected "Type").</li>
	<li style="margin-bottom: 7px;"><b>Apply to pcs per single item line</b> — limits the number of product pieces within <u>a single shopping cart line</u> that will receive the discount.<br>
	<i>By default, the discount applies to the entire quantity of the line item. If you need to apply the discount only to 1 pc out of 5 added (e.g., "buy second item at half price" promo), specify 1 here.</i></li>
	<li style="margin-bottom: 7px;"><b>Disable discount if total items in cart &lt;=</b> — upper threshold for the <u>total number of unique items</u> in the customer\'s cart.<br>
	<i>Example: a 15% discount on the 3rd item is active as long as there are maximum 5 unique items in the cart. As soon as the customer adds a 6th item, this discount turns off.</i></li>
	<li style="margin-bottom: 7px;"><b>Enable discount if total items in cart &gt;=</b> — lower threshold for the <u>total number of unique items</u> in the cart that activates the rule.<br>
	<i>Example: you need to give a 50% discount on the 2nd item, but only if there are at least 5 different items collected in the cart.</i></li>
</ul>

<br/>
<b>⚠️ Important table behavior rule:</b>
<ul style="margin-top: 5px; padding-left: 20px; list-style-type: disc;">
	<li style="margin-bottom: 5px;">If the customer puts more unique items into the cart than configured rows in the table, all subsequent products will <b>automatically inherit the conditions from the very last row</b>; if you want to prevent the discount from spreading to all subsequent items, make sure to set the very last row value to <b>0</b>.</li>
</ul>';

$MESS["SCODER_BUYMORE_SECTION_PRIORITY"] = "Settings for the generated rules for working with the basket (these settings are identical to the settings for the rules for working with the basket):";
$MESS["SCODER_BUYMORE_PRIORITY"] = "Applicability Priority:";
$MESS["SCODER_BUYMORE_PRIORITY_DESCR"] = "(the higher the priority, the earlier it will apply)";
$MESS["SCODER_BUYMORE_LAST_DISCOUNT"] = "Stop further application of the rules:";
$MESS["SCODER_BUYMORE_LAST_LEVEL_DISCOUNT"] = "Stop applying discounts at current priority level:";
$MESS["SCODER_BUYMORE_SORT_DESCR"] = "(the smaller the index, the earlier it will apply)";
$MESS["SCODER_BUYMORE_SORT_2"] = "Priority level sort index:";
$MESS["SCODER_BUYMORE_EDIT_TAB_NAME_GROUPS"] = "Limitations";
$MESS["SCODER_BUYMORE_USER_GROUPS"] = "Discounted user groups:";

$MESS['SCODER_BUYMORE_DEMO_MESAGE_EXPIRED'] = '<span class="required">The demo mode of the <b>Buy more - pay less </b> module has expired.</span><br/><a href="http://marketplace.1c-bitrix.ru/tobasket.php?ID=scoder.buymore">Buy the module</a> to resume its operation.';
$MESS["SCODER_BUYMORE_MORE_SETTINGS"] = "Additional terms";
$MESS["SCODER_BUYMORE_CONSIDER_QUANTITY"] = "Duplicate a product in the cart when its quantity changes:";
$MESS["SCODER_BUYMORE_TOOLS"] = "Service (applies to all sites)";
$MESS["SCODER_BUYMORE_IS_DELETE_DISCOUNTS"] = "Enable cleaning of generated rules (automatically, using an agent)";
$MESS["SCODER_BUYMORE_PRODUCTS"] = "ID of products to which the share is applied";
$MESS["SCODER_BUYMORE_PRODUCTS_UNSET"] = "ID of goods that should not be included in the discount calculation";
$MESS["SCODER_BUYMORE_PAYSYSTEMS"] = "Payment systems";
$MESS["SCODER_BUYMORE_CHECK_COUPON"] = 'Do not count products for which <a rel="nofollow" target="_blank" href="https://dev.1c-bitrix.ru/learning/course/?COURSE_ID=42&LESSON_ID=3453&LESSON_PATH=3912.5040.8447.5292.3453">product discount coupons</a> have been applied';
$MESS["SCODER_BUUMORE_ACTIVE"] = "Activity (after deactivation, be sure to start cleaning the generated rules)";
$MESS["SCODER_BUYMORE_REINDEX"] = "Clear generated rules";
$MESS["SCODER_BUYMORE_REINDEX_START"] = "Launch";

$MESS["SCODER_BUYMORE_IBLOCKS"] = "Select information blocks for which discounts apply:";
$MESS["SCODER_BUYMORE_ONLY_COUPONS"] = 'Apply promotion only if <a rel="nofollow" target="_blank" href="https://dev.1c-bitrix.ru/learning/course/?COURSE_ID=42&LESSON_ID=3453&LESSON_PATH=3912.5040.8447.5292.3453">product discount coupons</a> are applied:';
$MESS["SCODER_BUYMORE_FILTERS"] = "Product filter: ";
$MESS["SCODER_BUYMORE_IS_FILTER"] = "Limit the list of participating products using a filter";
$MESS["SCODER_BUYMORE_IS_FILTER_HINT"] = "Allows you to limit the list of products in the cart to which the promotion applies (e.g., by sections, properties, or brands).<br/>
If no conditions are set, the promotion applies to the entire catalog.<br/>
If conditions are set, only products that meet the filter conditions will be included in the quantity count.<br/><br/>
Important for configuration:<br>1. First, select information blocks in the \"Select information blocks\" option (including the SKU information block, if used).<br>2. After any change to this option (checking or unchecking), make sure to save the profile to refresh the page and open access to the visual condition builders.";
$MESS["SCODER_BUYMORE_IS_FILTER_PARENT"] = "Apply parent product filters to its SKU (AND logic)";
$MESS["SCODER_BUYMORE_IS_FILTER_PARENT_HINT"] = "If unchecked, the module only checks the conditions from the SKU filter (parent product conditions are ignored). If checked, both filters—the parent product and the SKU itself—must be met simultaneously.";
$MESS["SCODER_BUYMORE_PRICE_TYPES"] = "Exclude price types from promotion:";
$MESS["SCODER_BUYMORE_PRICE_TYPES_HINT"] = "The module will skip products with the specified prices; they will not receive a discount and will not be counted towards the quantity.";


$MESS["SCODER_BUYMORE_EDIT_TAB_NAME_COND_ADD"] = "Additional conditions";
$MESS["SCODER_BUYMORE_CHECK_COUPON_HINT"] = "Please note that these are discount coupons, not cart rules coupons. To enable discounts, you need to perform additional settings - <a rel='nofollow' target='_blank' href='https://dev.1c-bitrix.ru/learning/course/?COURSE_ID=42&LESSON_ID=6683&LESSON_PATH=3912.5040.6683'>Two modes of operation of the online store</a>";
$MESS["SCODER_BUYMORE_CONSIDER_QUANTITY_HINT"] = "Please note that free technical support for the operation of the module is not provided when this option is enabled. additional settings are required on the side of your website. Suggestions that might work - <a rel='nofollow' target='_blank' href='https://арама.рф/doc/buymore/ajax/'>Updating the 1C-Bitrix cart using the Ajax method</a>";
?>