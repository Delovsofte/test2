<?php

namespace Foliadesign\Promo;

use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\EventManager;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;

Loc::loadMessages(__FILE__);

/**
 * Пробный период Маркетплейса.
 *
 * Проверку срока Маркетплейс сам встраивает в include.php при публикации: после срока include.php
 * возвращает false, модуль не подключается, и ядро перестаёт вызывать его обработчики, агенты и страницы.
 * Этот файл ядро подключает по пути (обработчик main:OnPageStart записан на модуль main — ядро грузит только
 * обработчики установленных модулей, а для main не вызывает includeModule), поэтому он работает и после срока и включает обратно только KEEP — то, без чего пострадали бы покупатели магазина.
 */
final class Trial
{
	public const MODULE = 'foliadesign.promo';
	public const URL = 'https://marketplace.1c-bitrix.ru/solutions/foliadesign.promo/';
	private const LANG = 'FD_PROMO_TRIAL_';
	/** Путь, под которым зарегистрирован обработчик OnPageStart. */
	private const OPTION = 'trial_handler';
	/** Состояние, о котором уже есть уведомление в админке. */
	private const NOTIFIED = 'trial_notified';
	private const TAG = 'FD_PROMO_TRIAL';

	/** Работает и после срока: [модуль, событие, класс, метод, старый формат вызова, сортировка]. */
	private const KEEP = [
		['sale', 'onBuildDiscountActionInterfaceControls', Action::class, 'onBuild', false, 100],
	];

	private static ?int $state = null;

	/** Loader::MODULE_INSTALLED (куплен), MODULE_DEMO, MODULE_DEMO_EXPIRED или MODULE_NOT_FOUND. */
	public static function state(): int
	{
		return self::$state ??= Loader::includeSharewareModule(self::MODULE);
	}

	/** Пробный период закончился: работает только KEEP. */
	public static function expired(): bool
	{
		return self::state() === Loader::MODULE_DEMO_EXPIRED;
	}

	/** Модуль установлен: работает целиком или, после срока, его оставшаяся часть. */
	public static function kept(): bool
	{
		return self::state() !== Loader::MODULE_NOT_FOUND;
	}

	/** main:OnPageStart. После срока подключает обработчики из KEEP — ядро само их уже не вызовет. */
	public static function boot(): void
	{
		self::notify();
		if (!self::expired())
		{
			return;
		}
		// Когда include.php возвращает false, ядро снимает автозагрузку классов модуля из lib/ — ставим её обратно.
		Loader::registerNamespace(__NAMESPACE__, dirname(__DIR__) . '/lib');
		$em = EventManager::getInstance();
		foreach (self::KEEP as [$from, $event, $class, $method, $old, $sort])
		{
			// Обработчик без класса уронил бы каждую страницу сайта. Класс не подгружаем: на старте страницы
			// ещё не подключены модули, от которых он может наследоваться (каталог, магазин).
			$file = dirname(__DIR__) . '/lib/' . strtolower(str_replace('\\', '/', substr($class, strlen(__NAMESPACE__) + 1))) . '.php';
			if (!is_file($file))
			{
				continue;
			}
			$old
				? $em->addEventHandlerCompatible($from, $event, [$class, $method], false, $sort)
				: $em->addEventHandler($from, $event, [$class, $method], false, $sort);
		}
	}

	/**
	 * Уведомление вверху админки (рабочий стол и все страницы): пробная версия — можно закрыть,
	 * срок вышел — нельзя. Пишется только при смене состояния.
	 */
	private static function notify(): void
	{
		$state = self::state();
		if ($state === Loader::MODULE_NOT_FOUND || Option::get(self::MODULE, self::NOTIFIED, '') === (string)$state)
		{
			return;
		}
		Option::set(self::MODULE, self::NOTIFIED, (string)$state);
		\CAdminNotify::DeleteByTag(self::TAG);
		if ($state === Loader::MODULE_DEMO || $state === Loader::MODULE_DEMO_EXPIRED)
		{
			$expired = $state === Loader::MODULE_DEMO_EXPIRED;
			\CAdminNotify::Add([
				'MODULE_ID' => self::MODULE,
				'TAG' => self::TAG,
				'MESSAGE' => self::text($expired ? 'NOTIFY_EXPIRED' : 'NOTIFY_DEMO'),
				'NOTIFY_TYPE' => $expired ? \CAdminNotify::TYPE_ERROR : \CAdminNotify::TYPE_NORMAL,
				'ENABLE_CLOSE' => $expired ? 'N' : 'Y',
			]);
		}
	}

	public static function register(): void
	{
		self::unregister();
		EventManager::getInstance()->registerEventHandlerCompatible('main', 'OnPageStart', 'main', self::class, 'boot', 1, self::path());
		Option::set(self::MODULE, self::OPTION, self::path());
	}

	public static function unregister(): void
	{
		$em = EventManager::getInstance();
		foreach (array_unique([self::path(), Option::get(self::MODULE, self::OPTION, '')]) as $path)
		{
			if ($path !== '')
			{
				$em->unRegisterEventHandler('main', 'OnPageStart', 'main', self::class, 'boot', $path);
			}
		}
		Option::delete(self::MODULE, ['name' => self::OPTION]);
		Option::delete(self::MODULE, ['name' => self::NOTIFIED]);
		\CAdminNotify::DeleteByTag(self::TAG);
	}

	/** Из include.php: после обновления модуля или переноса его папки обработчик встаёт сам. */
	public static function ensure(): void
	{
		if (Option::get(self::MODULE, self::OPTION, '') !== self::path())
		{
			self::register();
		}
	}

	/**
	 * Путь к этому файлу от /bitrix. Старый формат вызова ищет файл только внутри /bitrix, новый — в /local,
	 * затем в /bitrix; «/..» дотягивается до /local/modules в обоих. Купленный модуль стоит в /bitrix/modules.
	 */
	private static function path(): string
	{
		$root = rtrim(str_replace('\\', '/', (string)realpath(Application::getDocumentRoot())), '/');
		$file = str_replace('\\', '/', (string)realpath(__FILE__));
		$relative = str_starts_with($file, $root . '/') ? substr($file, strlen($root)) : '/local/modules/' . self::MODULE . '/lib/trial.php';
		return str_starts_with($relative, '/bitrix/') ? substr($relative, strlen('/bitrix')) : '/..' . $relative;
	}

	/** Плашка в админке: пробная версия — что останется после срока; срок вышел — что работает и где купить. */
	public static function note(): void
	{
		$state = self::state();
		if ($state === Loader::MODULE_DEMO)
		{
			echo BeginNote() . self::text('DEMO') . EndNote();
		}
		elseif ($state === Loader::MODULE_DEMO_EXPIRED)
		{
			\CAdminMessage::ShowMessage(['TYPE' => 'ERROR', 'MESSAGE' => self::text('TITLE'), 'DETAILS' => self::text('EXPIRED'), 'HTML' => true]);
		}
	}

	public static function text(string $code): string
	{
		return (string)Loc::getMessage(self::LANG . $code, ['#URL#' => self::URL]);
	}
}
