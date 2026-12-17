<?php
declare(strict_types=1);

namespace DuckTracking\Routing;

use Nette\Application\Routers\RouteList;

final class RouterFactory
{
	public static function create(): RouteList
	{
		$routes = new RouteList;
		$routes->addRoute('', 'Shipment:default');
		$routes->addRoute('cron/<action>', 'Cron:default');
		$routes->addRoute('settings/mail/mailboxes/<id [1-9][0-9]*>/edit', 'Mail:editMailbox');
		$routes->addRoute('settings/mail[/<action>]', 'Mail:default');
		$routes->addRoute('settings', 'Mail:default', oneWay: true);
		$routes->addRoute('mail[/<action>]', 'Mail:default', oneWay: true);
		$routes->addRoute('login', 'Sign:default');
		$routes->addRoute('logout', 'Sign:out');
		$routes->addRoute('settings/notifications[/<action>]', 'Notification:default');
		$routes->addRoute('settings/tracking/<id [1-9][0-9]*>/check', 'Tracking:check');
		$routes->addRoute('settings/tracking', 'Tracking:default');
		$routes->addRoute('shipments/<id [1-9][0-9]*>[/<action>]', 'Shipment:detail');
		$routes->addRoute('shipments/<action>', 'Shipment:');
		return $routes;
	}
}
