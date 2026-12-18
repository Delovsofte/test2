<?
$MESS["SCODER_BUYMORE_EDIT_TAB_NAME_COMMON"] = "Параметры";
$MESS["SCODER_BUYMORE_EDIT_TAB_TITLE_COMMON"] = "Общие параметры профиля";
$MESS["SCODER_BUYMORE_EDIT_TITLE_ADD"] = "Создание профиля";

$MESS["SCODER_BUYMORE_EDIT_TITLE_UPDATE"] = "Редактирование профиля с кодом #ID#";
$MESS["SCODER_BUYMORE_EDIT_TITLE_COPY"] = "Копирование профиля с кодом #ID#";
$MESS["SCODER_BASET_CONTEXT_EVENT_LIST"] = "Список профилей";

$MESS["SCODER_BUYMORE_ERR_SAVE"] = "Ошибки при сохранении";
$MESS["ACCESS_DENIED"] = "Доступ запрещен";

$MESS["SCODER_BUYMORE_FIELD_ID"] = "ID:";
$MESS["SCODER_BUYMORE_FIELD_ACTIVE"] = "Активность:";
$MESS["SCODER_BUYMORE_FIELD_DISCOUNTS_PERIOD"] = "Период активности:";
$MESS["SCODER_BUYMORE_EMPTY"] = "Без ограничений";
$MESS["SCODER_BUYMORE_INTERVAL"] = "Интервал";
$MESS["SCODER_BUYMORE_FIELD_NAME"] = "Название:";
$MESS["SCODER_BUYMORE_FIELD_SORT"] = "Сортировка:";
$MESS["SCODER_BUYMORE_SITE_ID"] = "Сайт:";

$MESS['SCODER_BUYMORE_CONDITIONS'] = 'Правила назначения скидок';
$MESS['SCODER_BUYMORE_SORT_PRICE'] = 'Тип назначения скидок:';
$MESS["SCODER_BUYMORE_SORT_PRICE_ASC"] = "По возрастанию цены";
$MESS["SCODER_BUYMORE_SORT_PRICE_DESC"] = "По убыванию цены";
$MESS["SCODER_BUYMORE_SORT_MIN"] = "Минимизировать скидки";
$MESS["SCODER_BUYMORE_SORT_MAX"] = "Максимизировать скидки";
$MESS["SCODER_BUYMORE_SORT_ID_ASC"] = "По возрастаю ИД";
$MESS["SCODER_BUYMORE_SORT_ID_DESC"] = "По убыванию ИД";
$MESS["SCODER_BUYMORE_SORT_NAME_ASC"] = "По алфавиту (от А до Я)";
$MESS["SCODER_BUYMORE_SORT_NAME_DESC"] = "По алфавиту (от Я до А)";

$MESS["SCODER_BUYMORE_TYPE_P"] = "процент";
$MESS["SCODER_BUYMORE_TYPE_F"] = "фиксированный";
$MESS["SCODER_BUYMORE_NUM"] = "№";
$MESS["SCODER_BUYMORE_VALUE"] = "Величина";
$MESS["SCODER_BUYMORE_TYPE"] = "Тип";
$MESS["SCODER_BUYMORE_SET_PRICE"] = "Установить цену";
$MESS["SCODER_BUYMORE_QUANTITY"] = "Применять к шт. в одной позиции";
$MESS["SCODER_BUYMORE_MAX_COUNT"] = "Отключать скидку, если всего в корзине шт. <=";
$MESS["SCODER_BUYMORE_MIN_COUNT"] = "Включать скидку, если всего в корзине шт. >=";
$MESS["SCODER_MORE"] = "Добавить еще";
$MESS['SCODER_BUYMORE_COND'] = '
<b>💡 Инструкция по настройке параметров скидок:</b>
<ul style="margin-top: 5px; padding-left: 20px; list-style-type: disc;">
	<li style="margin-bottom: 7px;"><b>Величина</b> — размер скидки или новая стоимость товара.</li>
	<li style="margin-bottom: 7px;"><b>Тип</b> — определяет, в чём рассчитывается выгода: в процентах (%) или как фиксированная сумма в валюте сайта.</li>
	<li style="margin-bottom: 7px;"><b>Установить цену</b> — если флаг выключен, то к товару применяется скидка, равная «Величине». Если флаг включен, то цена товара в корзине становится равной этой «Величине» (в % или фиксировано, в зависимости от выбранного «Типа»).</li>
	<li style="margin-bottom: 7px;"><b>Применять к шт. в одной позиции</b> — ограничивает количество штук товара внутри <u>одной строки</u> корзины, на которое сработает скидка.<br>
	<i>По умолчанию скидка применяется ко всему объёму позиции. Если нужно дать скидку только на 1 шт. из 5 добавленных (например, акция «второй товар за полцены»), укажите здесь 1.</i></li>
	<li style="margin-bottom: 7px;"><b>Отключать скидку, если всего в корзине шт. &lt;=</b> — верхний лимит для <u>общего количества позиций</u> во всей корзине покупателя.<br>
	<i>Пример: скидка 15% на 3-й товар действует, пока в корзине максимум 5 позиций. Как только покупатель добавит 6-ю позицию, эта скидка отключится.</i></li>
	<li style="margin-bottom: 7px;"><b>Включать скидку, если всего в корзине шт. &gt;=</b> — нижний порог для <u>общего количества позиций</u> во всей корзине, активирующий правило.<br>
	<i>Пример: нужно дать скидку 50% на 2-й товар, но только если всего в корзине собрано не меньше 5 разных позиций.</i></li>
</ul>
<br/>
<b>⚠️ Важное правило работы таблицы:</b>
<ul style="margin-top: 5px; padding-left: 20px; list-style-type: disc;">
	<li style="margin-bottom: 5px;">Если покупатель положит в корзину больше позиций, чем настроено строк в таблице, то ко всем последующим товарам <b>автоматически применятся условия из самой последней строки</b>; если нужно, чтобы на все последующие товары скидка не распространялась, обязательно сделайте последнюю строку таблицы с величиной скидки <b>0</b>.</li>
</ul>';

$MESS["SCODER_BUYMORE_SECTION_PRIORITY"] = "Настройки генерируемых правил работы с корзиной (данные настройки идентичны настройкам <a target='_blank' href='/bitrix/admin/sale_discount.php?lang=#LANGUAGE_ID#'>правил работы с корзиной</a>):";
$MESS["SCODER_BUYMORE_PRIORITY"] = "Приоритет применимости:";
$MESS["SCODER_BUYMORE_PRIORITY_DESCR"] = "(чем больше приоритет, тем раньше применится)";
$MESS["SCODER_BUYMORE_LAST_DISCOUNT"] = "Прекратить дальнейшее применение правил:";
$MESS["SCODER_BUYMORE_LAST_LEVEL_DISCOUNT"] = "Прекратить применение скидок на текущем уровне приоритетов:";
$MESS["SCODER_BUYMORE_SORT_DESCR"] = "(чем меньше индекс, тем раньше применится)";
$MESS["SCODER_BUYMORE_SORT_2"] = "Индекс сортировки в уровне приоритета:";
$MESS["SCODER_BUYMORE_EDIT_TAB_NAME_GROUPS"] = "Ограничения";
$MESS["SCODER_BUYMORE_USER_GROUPS"] = "Группы пользователей, на которые распространяются  скидки:";

$MESS['SCODER_BUYMORE_DEMO_MESAGE_EXPIRED'] = '<span class="required">Демонстрационный режим работы модуля <b>Покупай больше - плати меньше</b> истек.</span><br/><a href="http://marketplace.1c-bitrix.ru/tobasket.php?ID=scoder.buymore">Купите модуль</a> для возобновления его работы.';
$MESS["SCODER_BUYMORE_MORE_SETTINGS"] = "Дополнительные условия";
$MESS["SCODER_BUYMORE_CONSIDER_QUANTITY"] = "Дублировать товар в корзине при изменении его количества:";
$MESS["SCODER_BUYMORE_TOOLS"] = "Служебные (относится ко всем сайтам)";
$MESS["SCODER_BUYMORE_IS_DELETE_DISCOUNTS"] = "Включить очистку сгенерированных правил (автоматически, с помощью агента)";
$MESS["SCODER_BUYMORE_PRODUCTS"] = "ID товаров, участвующих в акции:";
$MESS["SCODER_BUYMORE_PRODUCTS_UNSET"] = "ID товаров, игнорируемых при подсчете:";
$MESS["SCODER_BUYMORE_PAYSYSTEMS"] = "Платежные системы";
$MESS["SCODER_BUYMORE_CHECK_COUPON"] = 'Не учитывать товары, для которых применены <a rel="nofollow" target="_blank" href="https://dev.1c-bitrix.ru/learning/course/?COURSE_ID=42&LESSON_ID=3453&LESSON_PATH=3912.5040.8447.5292.3453">купоны скидок на товар</a>:';
$MESS["SCODER_BUUMORE_ACTIVE"] = "Активность (после деактивации обязательно запустите очистку сгенерированных правил)";
$MESS["SCODER_BUYMORE_REINDEX"] = "Очистка сгенерированных правил";
$MESS["SCODER_BUYMORE_REINDEX_START"] = "Запуск";

$MESS["SCODER_BUYMORE_IBLOCKS"] = "Выберите инфоблоки, на товары которых распространяются скидки:";
$MESS["SCODER_BUYMORE_ONLY_COUPONS"] = 'Применять акцию, если только применены <a rel="nofollow" target="_blank" href="https://dev.1c-bitrix.ru/learning/course/?COURSE_ID=42&LESSON_ID=3453&LESSON_PATH=3912.5040.8447.5292.3453">купоны скидок на товар</a>:';
$MESS["SCODER_BUYMORE_FILTERS"] = "Фильтр товаров: ";
$MESS["SCODER_BUYMORE_IS_FILTER"] = "Ограничить список участвующих товаров с помощью фильтра";
$MESS["SCODER_BUYMORE_IS_FILTER_HINT"] = "Позволяет ограничить список товаров в корзине, на которые действует акция (например, по разделам, свойствам или брендам).<br/>
Если условия не заданы, акция применится ко всему каталогу.<br/>
Если условия заданы, то в подсчете количества будут учитываться только товары, удовлетворяющие условиям фильтров.<br/><br/>
Важно для настройки:<br>1. Сначала укажите инфоблоки в опции «Выберите инфоблоки» (включая инфоблок торговых предложений, если они используются).<br>2. После любого изменения этой опции (включения или снятия) обязательно сохраните профиль, чтобы обновить страницу и открыть доступ к визуальным конструкторам условий.";
$MESS["SCODER_BUYMORE_IS_FILTER_PARENT"] = "Учитывать фильтр родительского элемента для торговых предложений (Логика И):";
$MESS["SCODER_BUYMORE_IS_FILTER_PARENT_HINT"] = "Если флаг снят, то для товаров с SKU модуль проверяет только условия из фильтра торговых предложений (условия основного товара игнорируются). Если флаг установлен, для SKU должны одновременно выполниться оба фильтра — и родительского товара, и самого предложения.";
$MESS["SCODER_BUYMORE_PRICE_TYPES"] = "Исключить из акции типы цен:";
$MESS["SCODER_BUYMORE_PRICE_TYPES_HINT"] = "Модуль пропустит товары с указанными типами цен, они не получат скидку и не будут учитываться при подсчете количества.";

$MESS["SCODER_BUYMORE_EDIT_TAB_NAME_COND_ADD"] = "Дополнительные условия";
$MESS["SCODER_BUYMORE_CHECK_COUPON_HINT"] = "Обратите внимание, что речь идет о купонах скидок, а не купонов правил работы с корзиной.<br/>
Чтобы подключить скидки необходимо выполнить дополнительные настройки - <a rel='nofollow' target='_blank' href='https://dev.1c-bitrix.ru/learning/course/?COURSE_ID=42&LESSON_ID=6683&LESSON_PATH=3912.5040.6683'>Два режима работы Интернет-магазина</a>";
$MESS["SCODER_BUYMORE_CONSIDER_QUANTITY_HINT"] = "Обратите внимание, что бесплатная техническая поддержка по работе модуля при включенной опции не оказывается, т.к. требуются дополнительные настройки на стороне Вашего веб-сайта.<br/>
Рекомендации, которые могут подойти - <a rel='nofollow' target='_blank' href='https://арама.рф/doc/buymore/ajax/'>обновление корзины методом Ajax</a>";
?>