<?php
declare(strict_types=1);

use DuckTracking\Store;
use Nette\Forms\Form;

ini_set('display_errors', '0');
session_set_cookie_params(['httponly'=>true,'secure'=>getenv('DUCK_LOCAL') !== '1','samesite'=>'Lax']);
ini_set('session.use_strict_mode','1');
session_start();
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

function redirectHome(): never
{
    header('Location: ./',true,303);
    exit;
}

try {
    $store = require dirname(__DIR__) . '/app/bootstrap.php';
    $owner = $_SESSION['user'] ?? null;
    $csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    $error = null;
    $pin = null;
    $action = $_POST['action'] ?? '';
    $post = $_SERVER['REQUEST_METHOD'] === 'POST';
    if ($post && (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf,$_POST['csrf']))) {
        http_response_code(403);
        exit('Platnost formuláře vypršela.');
    }
    $edit = null;
    $form = new Form;
    $form->setAction('');
    $form->addHidden('csrf',$csrf);
    if (!$owner) {
        $form->addHidden('action','login');
        $form->addText('username','Jméno')->setRequired()->setMaxLength(80);
        $form->addPassword('password','Heslo')->setRequired();
        $form->addSubmit('submit','Přihlásit');
        if ($post && $action === 'login' && $form->isSuccess()) {
            $values = $form->getValues('array');
            $owner = $store->login($values['username'],$values['password'],$_SERVER['REMOTE_ADDR'] ?? '');
            if ($owner) {
                session_regenerate_id(true);
                $_SESSION = ['user'=>$owner];
                redirectHome();
            }
            $error = 'Přihlášení se nezdařilo.';
        }
    } else {
        try {
            if ($post && $action === 'logout') {
                $_SESSION = [];
                session_destroy();
                redirectHome();
            }
            if ($post && $action === 'receive') {
                $store->receive($owner,(int)$_POST['id']);
                redirectHome();
            }
            if ($post && $action === 'reveal') {
                $pin = $store->reveal($owner,(int)$_POST['id']);
            }
            if (isset($_GET['edit'])) {
                $edit = $store->owned($owner,(int)$_GET['edit']);
            }
            $form->addHidden('action','save');
            $form->addSelect('carrier','Dopravce',Store::CARRIERS)->setRequired();
            foreach (['tracking_number'=>'Číslo zásilky','order_reference'=>'Číslo objednávky','label'=>'Vlastní popisek','sender'=>'Odesílatel','tracking_url'=>'Odkaz na sledování'] as $name=>$title) {
                $limit = match ($name) {
                    'tracking_url'=>2048, 'label','sender'=>255, default=>100,
                };
                $form->addText($name,$title)->setMaxLength($limit);
            }
            $form->addPassword('pin','Výdejní kód')->setMaxLength(128);
            $form->addSubmit('submit',$edit ? 'Uložit změny' : 'Přidat zásilku');
            if ($edit && !$post) {
                $form->setDefaults(array_intersect_key($edit,array_flip(['carrier','tracking_number','order_reference','label','sender','tracking_url'])));
            }
            if ($post && $action === 'save' && $form->isSuccess()) {
                $store->save($owner,$edit ? (int)$edit['id'] : null,$form->getValues('array'));
                redirectHome();
            }
        } catch (DomainException $e) {
            $error = $e->getMessage();
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? null) !== 1062) {
                throw $e;
            }
            $error = 'Tuto zásilku již evidujete.';
        }
    }
    $latte = new Latte\Engine;
    $latte->setTempDirectory(sys_get_temp_dir() . '/ducktracking-latte');
    $latte->addFilter('pragueTime', static function (string $utc): string {
        $time = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
        return $time->setTimezone(new DateTimeZone('Europe/Prague'))->format('j. n. Y H:i');
    });
    $latte->render(dirname(__DIR__) . '/app/dashboard.latte',[
        'owner'=>$owner,'csrf'=>$csrf,'error'=>$error,'pin'=>$pin,'form'=>$form,'edit'=>$edit,
        'rows'=>$owner ? $store->all($owner) : [],'carriers'=>Store::CARRIERS,'states'=>Store::STATES,
    ]);
} catch (Throwable $e) {
    error_log('DuckTracking: ' . $e::class . ' in ' . basename($e->getFile()) . ':' . $e->getLine());
    http_response_code(500);
    echo 'Aplikaci se nepodařilo načíst.';
}
