<?php
/* GET ?device=… -> { rewards: [...] }  unused, unexpired rewards for this browser and the signed-in customer */
require __DIR__ . '/../app/bootstrap.php';
$c = current_customer();
json_out(['rewards' => array_map('reward_out', open_rewards(device_id(get('device')), $c ? (int) $c['id'] : null))]);
