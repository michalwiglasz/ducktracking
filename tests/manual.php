<?php
declare(strict_types=1);

if (getenv('DUCK_LOCAL') !== '1') {
    throw new RuntimeException('Spouštějte jen v lokálním Compose prostředí.');
}
$store = require dirname(__DIR__) . '/app/bootstrap.php';
function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}
function denied(callable $fn): void
{
    try {
        $fn();
    } catch (DomainException) {
        return;
    }
    throw new RuntimeException('Operace měla být odmítnuta.');
}
$users = [];
$name = 'test-' . bin2hex(random_bytes(6));
$password = bin2hex(random_bytes(16));
try {
    foreach ([$name,$name . '-other'] as $login) {
        $db->prepare('INSERT INTO users(username,password_hash) VALUES (?,?)')->execute([$login,password_hash($password,PASSWORD_DEFAULT)]);
        $users[] = (int)$db->lastInsertId();
    }
    [$a,$b] = $users;
    $fields = ['carrier'=>'alza','tracking_number'=>'','order_reference'=>'TEST-01','sender'=>'Alza','label'=>'První objednávka','tracking_url'=>'https://www.alza.cz/','pin'=>'001234'];
    $id = $store->save($a,null,$fields);
    check($store->reveal($a,$id) === '001234','PIN se změnil.');
    check($store->all($b) === [],'Cizí zásilka v seznamu.');
    denied(fn()=>$store->reveal($b,$id));
    denied(fn()=>$store->receive($b,$id));
    denied(fn()=>$store->save($b,$id,$fields));
    denied(fn()=>$store->save($a,null,array_replace($fields,['tracking_url'=>'https://www.alza.cz.example.org/'])));
    $store->save($a,$id,array_replace($fields,['label'=>'Změna','pin'=>'']));
    check($store->owned($a,$id)['label'] === 'Změna' && $store->reveal($a,$id) === '001234','Úprava zásilky.');
    $store->receive($a,$id);
    $store->receive($a,$id);
    denied(fn()=>$store->reveal($a,$id));
    check($store->owned($a,$id)['status'] === 'delivered','Uzavření zásilky.');
    $stmt = $db->prepare('SELECT COUNT(*) FROM shipment_events WHERE shipment_id=?');
    $stmt->execute([$id]);
    check((int)$stmt->fetchColumn() === 2,'Opakované uzavření vytvořilo událost.');
    // Exercise the real Nette form, session cookie rotation and CSRF validation.
    $cookies = [];
    $request = function (?array $data=null) use (&$cookies): array {
        $headers = ['Cookie: ' . implode('; ', $cookies)];
        if ($data !== null) {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            $headers[] = 'Origin: http://localhost';
            $headers[] = 'Sec-Fetch-Site: same-origin';
        }
        $context = stream_context_create(['http'=>['method'=>$data === null ? 'GET' : 'POST',
            'header'=>$headers,'content'=>$data === null ? '' : http_build_query($data),'follow_location'=>0,'ignore_errors'=>true]]);
        $body = file_get_contents('http://localhost/',false,$context);
        foreach ($http_response_header as $header) {
            if (preg_match('/^Set-Cookie: ([^=]+)=([^;]*)/i',$header,$m)) {
                $cookies[$m[1]] = $m[1] . '=' . $m[2];
            }
        }
        return [$http_response_header[0],$body];
    };
    [, $page] = $request();
    preg_match('/name="csrf" value="([^"]+)"/',$page,$m);
    check(isset($m[1]),'Chybí CSRF pole.');
    [$status] = $request(['action'=>'login','csrf'=>'bad']);
    check(str_contains($status,'403'),'CSRF neodmítnuto.');
    [$status] = $request(['action'=>'login','csrf'=>$m[1],'username'=>$name,'password'=>$password,'submit'=>'Přihlásit']);
    check(str_contains($status,'303'),'Přihlášení přes web selhalo.');
    [, $page] = $request();
    check(str_contains($page,'Moje zásilky') && str_contains($page,'Změna'),'Přehled přes HTTP selhal.');
    preg_match('/name="csrf" value="([^"]+)"/',$page,$m);
    [$status] = $request(array_replace($fields,[
        'csrf'=>$m[1], 'action'=>'save', 'submit'=>'Přidat zásilku', 'carrier'=>'ppl',
        'tracking_number'=>'001122', 'order_reference'=>'', 'tracking_url'=>'', 'label'=>'Balík z formuláře',
    ]));
    check(str_contains($status,'303'),'Vložení přes web selhalo.');
    [, $page] = $request();
    check(str_contains($page,'Balík z formuláře') && !str_contains($page,'001234'),'Přehled zásilky nebo utajení PINu.');
    echo "OK: evidence, izolace účtů, PIN, historie, přihlášení a CSRF přes HTTP.\n";
} finally {
    foreach ($users as $id) {
        $db->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
    }
}
