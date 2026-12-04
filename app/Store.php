<?php
declare(strict_types=1);

namespace DuckTracking;

use DomainException;
use PDO;
use Throwable;

final class Store
{
    public const CARRIERS = ['alza'=>'Alza', 'balikovna'=>'Balíkovna', 'dpd'=>'DPD', 'gls'=>'GLS', 'ppl'=>'PPL', 'zasilkovna'=>'Zásilkovna'];
    public const STATES = ['registered'=>'Evidováno','preparing'=>'Připravuje se','shipped'=>'Odesláno','in_transit'=>'Na cestě','ready_for_pickup'=>'K vyzvednutí','delivered'=>'Doručeno / vyzvednuto'];
    private const HOSTS = [
        'alza'=>['www.alza.cz'], 'balikovna'=>['www.balikovna.cz'], 'dpd'=>['www.dpd.com','tracking.dpd.de','my.dpd.cz'],
        'gls'=>['gls-group.eu','gls-group.com'], 'ppl'=>['www.ppl.cz'], 'zasilkovna'=>['tracking.packeta.com','tracking.zasilkovna.cz'],
    ];

    public function __construct(private PDO $db, private string $key) {}

    private function query(string $sql, array $params = []): \PDOStatement
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    private function transaction(callable $fn): mixed
    {
        $this->db->beginTransaction();
        try {
            $result = $fn();
            $this->db->commit();
            return $result;
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function login(string $name, string $password, string $address): ?int
    {
        // Commit failed attempts before password verification so concurrent requests count.
        $allowed = $this->transaction(function () use ($name, $address) {
            $allowed = true;
            foreach (['account'=>mb_strtolower(trim($name)), 'address'=>$address] as $scope=>$value) {
                $digest = hash_hmac('sha256', $value, $this->key, true);
                $this->query("INSERT INTO login_limits VALUES (?, ?, 1, UTC_TIMESTAMP() + INTERVAL 10 MINUTE)
                    ON DUPLICATE KEY UPDATE attempts=IF(expires_at<=UTC_TIMESTAMP(),1,attempts+1),
                    expires_at=IF(expires_at<=UTC_TIMESTAMP(),VALUES(expires_at),expires_at)", [$scope,$digest]);
                $count = $this->query('SELECT attempts FROM login_limits WHERE scope=? AND key_hash=?',[$scope,$digest])->fetchColumn();
                $allowed = $allowed && $count <= ($scope === 'account' ? 10 : 50);
            }
            return $allowed;
        });
        if (!$allowed) {
            return null;
        }
        $user = $this->query('SELECT * FROM users WHERE username=?',[trim($name)])->fetch();
        $hash = $user['password_hash'] ?? '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
        if (!password_verify($password,$hash) || !$user) {
            return null;
        }
        if (password_needs_rehash($hash,PASSWORD_DEFAULT)) {
            $this->query('UPDATE users SET password_hash=? WHERE id=? AND password_hash=?',
                [password_hash($password,PASSWORD_DEFAULT),$user['id'],$hash]);
        }
        return (int)$user['id'];
    }

    public function all(int $owner): array
    {
        return $this->query('SELECT s.*, EXISTS(SELECT 1 FROM shipment_pickup_credentials c WHERE c.shipment_id=s.id AND (c.expires_at IS NULL OR c.expires_at>UTC_TIMESTAMP())) AS has_pin
            FROM shipments s WHERE user_id=? ORDER BY status="delivered", created_at DESC, id DESC',[$owner])->fetchAll();
    }

    public function save(int $owner, ?int $id, array $fields): int
    {
        $carrier = $fields['carrier'];
        $number = trim($fields['tracking_number']);
        $order = trim($fields['order_reference']);
        $url = trim($fields['tracking_url']);
        if (!isset(self::CARRIERS[$carrier]) || ($number === '' && ($carrier !== 'alza' || $order === ''))) {
            throw new DomainException('Vyplňte číslo zásilky nebo číslo objednávky Alzy.');
        }
        if ($url !== '') {
            $parts = parse_url($url);
            if (!filter_var($url,FILTER_VALIDATE_URL) || ($parts['scheme'] ?? '') !== 'https'
                || !in_array(strtolower($parts['host'] ?? ''),self::HOSTS[$carrier],true)
                || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || str_contains($url,'\\')) {
                throw new DomainException('Zadejte HTTPS odkaz na podporovanou doménu dopravce.');
            }
        }
        $trackingKey = $carrier === 'zasilkovna' ? preg_replace('/\s+/u','',$number) : $number;
        return $this->transaction(function () use ($owner,$id,$fields,$carrier,$number,$trackingKey,$order,$url) {
            $this->query('SELECT id FROM users WHERE id=? FOR UPDATE',[$owner]);
            $params = [$carrier,$number === '' ? null : $number,$number === '' ? null : $trackingKey,$order === '' ? null : $order,
                trim($fields['label']),trim($fields['sender']),$url ?: null];
            if ($id === null) {
                $this->query('INSERT INTO shipments (carrier,tracking_number,tracking_key,order_reference,label,sender,tracking_url,user_id,status_at) VALUES (?,?,?,?,?,?,?,?,UTC_TIMESTAMP())',[...$params,$owner]);
                $id = (int)$this->db->lastInsertId();
                $this->event($id,'registered');
            } else {
                $this->owned($owner,$id);
                $this->query('UPDATE shipments SET carrier=?,tracking_number=?,tracking_key=?,order_reference=?,label=?,sender=?,tracking_url=? WHERE id=? AND user_id=?',[...$params,$id,$owner]);
            }
            if ($fields['pin'] !== '') {
                if ($this->owned($owner,$id)['status'] === 'delivered') {
                    throw new DomainException('Převzatá zásilka již nemůže mít výdejní kód.');
                }
                $nonce = random_bytes(24);
                $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($fields['pin'],(string)$id,$nonce,$this->key);
                $this->query("INSERT INTO shipment_pickup_credentials (shipment_id,ciphertext,nonce,source,effective_at,updated_at,expires_at)
                    SELECT id,?,?,'manual',UTC_TIMESTAMP(),UTC_TIMESTAMP(),pickup_until FROM shipments WHERE id=?
                    ON DUPLICATE KEY UPDATE ciphertext=VALUES(ciphertext),nonce=VALUES(nonce),source='manual',
                    effective_at=VALUES(effective_at),updated_at=VALUES(updated_at),expires_at=VALUES(expires_at)",[$cipher,$nonce,$id]);
            }
            return $id;
        });
    }

    public function owned(int $owner,int $id): array
    {
        return $this->query('SELECT * FROM shipments WHERE id=? AND user_id=?',[$id,$owner])->fetch()
            ?: throw new DomainException('Zásilka nebyla nalezena.');
    }

    public function reveal(int $owner,int $id): string
    {
        $row = $this->query("SELECT c.* FROM shipment_pickup_credentials c JOIN shipments s ON s.id=c.shipment_id
            WHERE s.user_id=? AND s.id=? AND s.status<>'delivered' AND (expires_at IS NULL OR expires_at>UTC_TIMESTAMP())",[$owner,$id])->fetch();
        if (!$row) {
            throw new DomainException('Výdejní kód není dostupný.');
        }
        $pin = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($row['ciphertext'],(string)$id,$row['nonce'],$this->key);
        return $pin === false ? throw new \RuntimeException('Nelze načíst výdejní kód.') : $pin;
    }

    public function receive(int $owner,int $id): void
    {
        $this->transaction(function () use ($owner,$id) {
            $stmt = $this->query("UPDATE shipments SET status='delivered',status_at=UTC_TIMESTAMP() WHERE user_id=? AND id=? AND status<>'delivered'",[$owner,$id]);
            if ($stmt->rowCount()) {
                $this->query('DELETE FROM shipment_pickup_credentials WHERE shipment_id=?',[$id]);
                $this->event($id,'delivered');
            } else {
                $this->owned($owner,$id);
            }
        });
    }

    private function event(int $id,string $status): void
    {
        $this->query("INSERT INTO shipment_events(shipment_id,source,event_kind,event_key,occurred_at,status)
            VALUES (?,'manual',?,?,UTC_TIMESTAMP(),?)",[$id,$status,hash('sha256',$status,true),$status]);
    }
}
