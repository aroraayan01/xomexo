<?php
/* Spin & Win, decided by the server.
   GET  ?device=… -> { spun: bool, segment?, reward? }   today's state
   POST {device}  -> { segment, reward|null }           spins (once a day)
   One spin per browser per day, at most 3 per IP per day. The browser only
   animates the wheel to the segment it is given. */
require __DIR__ . '/../app/bootstrap.php';

if (setting('spin_enabled') !== '1') json_out(['error' => 'Spin & Win is paused right now.'], 403);
$day = date('Y-m-d');
$c = current_customer();

function spin_state(array $s): array
{
    $r = $s['reward_id'] ? q1('SELECT * FROM rewards WHERE id = ?', [$s['reward_id']]) : null;
    return ['spun' => true, 'segment' => (int) $s['segment'], 'reward' => $r ? reward_out($r) : null];
}

if (!is_post()) {
    $device = device_id(get('device'));
    $s = $device ? q1('SELECT * FROM spins WHERE device = ? AND day = ?', [$device, $day]) : null;
    json_out($s ? spin_state($s) : ['spun' => false]);
}

$in = api_in();
$device = device_id($in['device'] ?? '');
if ($device === '') json_out(['error' => 'Please reload the page and try again.'], 400);
db()->exec('BEGIN IMMEDIATE'); // two clicks at once must not both win
if ($s = q1('SELECT * FROM spins WHERE device = ? AND day = ?', [$device, $day])) { db()->exec('COMMIT'); json_out(spin_state($s)); }
if ((int) qv('SELECT COUNT(*) FROM spins WHERE ip = ? AND day = ?', [client_ip(), $day]) >= 3) { db()->exec('COMMIT'); json_out(['error' => 'You have had your spins for today. Come back tomorrow.'], 429); }

$seg = weighted_pick(WHEEL, 1);
$reward = WHEEL[$seg][2] ? issue_reward(WHEEL[$seg][0], 'spin', $device, $c ? (int) $c['id'] : null, null, SPIN_DAYS) : null;
q('INSERT INTO spins (device, day, ip, segment, reward_id) VALUES (?, ?, ?, ?, ?)', [$device, $day, client_ip(), $seg, $reward['id'] ?? null]);
db()->exec('COMMIT');
json_out(['spun' => true, 'segment' => $seg, 'reward' => $reward ? reward_out($reward) : null]);
