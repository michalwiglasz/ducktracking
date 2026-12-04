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
        $routes->addRoute('prihlaseni', 'Sign:default');
        $routes->addRoute('odhlaseni', 'Sign:out');
        $routes->addRoute('zasilky/archiv', 'Shipment:archive');
        $routes->addRoute('zasilky/import', 'Shipment:import');
        $routes->addRoute('zasilky/nova', 'Shipment:add');
        $routes->addRoute('zasilky/<id [1-9][0-9]*>', 'Shipment:detail');
        $routes->addRoute('zasilky/<id [1-9][0-9]*>/upravit', 'Shipment:edit');
        $routes->addRoute('zasilky/<id [1-9][0-9]*>/kod', 'Shipment:code');
        $routes->addRoute('zasilky/<id [1-9][0-9]*>/prevzit', 'Shipment:receive');
        $routes->addRoute('zasilky/<id [1-9][0-9]*>/zrusit-potvrzeni', 'Shipment:undo');
        return $routes;
    }
}
