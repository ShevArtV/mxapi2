<?php
/**
 * PHP-резолвер mxApi: перенос данных при обновлении с версий до 1.3.0.
 *
 * Режим доступа фиксируется настройками, которых раньше не было: на работающем
 * сайте поведение не меняется, на новой установке действуют значения из
 * transport.settings.php. Vehicle настроек едет позже и созданное здесь не
 * перезапишет (UPDATE_OBJECT = false).
 *
 * Журнал: ответы больше не хранятся, запросы хранятся с маской.
 *
 * @var xPDOTransport $transport
 * @var array $options
 * @var modX $modx
 */
if ($transport->xpdo) {
    /** @var modX $modx */
    $modx =& $transport->xpdo;

    switch ($options[xPDOTransport::PACKAGE_ACTION]) {
        case xPDOTransport::ACTION_INSTALL:
        case xPDOTransport::ACTION_UPGRADE:
            $corePath = $modx->getOption('mxapi.core_path', null, $modx->getOption('core_path') . 'components/mxapi/');
            require_once $corePath . 'vendor/autoload.php';

            $prefix = $modx->getOption('table_prefix');
            $logTable = '`' . $prefix . 'mxapi_log`';
            $tokenTable = '`' . $prefix . 'mxapi_token`';
            $now = time();

            // Прежняя версия узнаётся по её настройке: на новой установке vehicle
            // настроек ещё не отработал и строки в базе нет.
            $isUpgrade = (bool)$modx->getCount('modSystemSetting', ['key' => 'mxapi.token_ttl']);
            $isFirst = $isUpgrade && !$modx->getCount('modSystemSetting', ['key' => 'mxapi.password_grant']);

            if ($isFirst) {
                // Вход sudo по паролю остаётся включён только там, где им пользуются.
                $sudo = $modx->query(
                    "SELECT (SELECT COUNT(*) FROM {$tokenTable} t JOIN `{$prefix}users` u ON u.id = t.user_id"
                    . " WHERE t.client_id = 0 AND u.sudo = 1)"
                    . " + (SELECT COUNT(*) FROM {$logTable} l JOIN `{$prefix}users` u ON u.id = l.user_id"
                    . " WHERE l.client_id = 0 AND l.status < 400 AND u.sudo = 1)"
                );
                $sudoUsed = $sudo ? (int)$sudo->fetchColumn() > 0 : false;

                $keep = [
                    'mxapi.password_grant' => ['1', 'combo-boolean'],
                    'mxapi.password_grant_sudo' => [$sudoUsed ? '1' : '0', 'combo-boolean'],
                    'mxapi.catalog_filter' => ['all', 'textfield'],
                ];
                foreach ($keep as $key => $row) {
                    if ($modx->getCount('modSystemSetting', ['key' => $key])) {
                        continue;
                    }
                    $setting = $modx->newObject('modSystemSetting');
                    $setting->fromArray([
                        'key' => $key,
                        'value' => $row[0],
                        'xtype' => $row[1],
                        'namespace' => 'mxapi',
                        'area' => 'mxapi_access',
                        'editedon' => null,
                    ], '', true, true);
                    $setting->save();
                }
                $modx->getCacheManager()->refresh(['system_settings' => []]);
                $modx->log(modX::LOG_LEVEL_INFO, '[mxapi] Вход по паролю оставлен включённым'
                    . ($sudoUsed ? ', для sudo тоже' : ', для sudo выключен') . '.');
            }

            // Журнал прежних версий: порциями по id, чтобы не держать его в памяти.
            $lastId = 0;
            $revoked = 0;
            $moved = 0;
            $cleaned = 0;
            $findToken = $modx->prepare("UPDATE {$tokenTable} SET revokedon = ? WHERE token_hash = ? AND revokedon = 0");
            $move = $modx->prepare(
                "INSERT IGNORE INTO `{$prefix}mxapi_idempotency`"
                . " (key_hash, fingerprint, status, response, createdon, expires_at) VALUES (?, '', ?, ?, ?, ?)"
            );
            $clean = $modx->prepare("UPDATE {$logTable} SET request_summary = ?, response_summary = NULL WHERE id = ?");

            while ($isUpgrade) {
                $rows = $modx->query("SELECT * FROM {$logTable} WHERE id > {$lastId} ORDER BY id LIMIT 200");
                $rows = $rows ? $rows->fetchAll(PDO::FETCH_ASSOC) : [];
                if (!$rows) {
                    break;
                }

                foreach ($rows as $row) {
                    $lastId = (int)$row['id'];
                    $response = (string)$row['response_summary'];
                    $isAuth = strpos($row['endpoint'], 'auth.') === 0;

                    if ($isAuth && preg_match_all('/"access_token"\s*:\s*"([^"]+)"/', $response, $found)) {
                        foreach ($found[1] as $token) {
                            $findToken->execute([$now, hash('sha256', $token)]);
                            $revoked += $findToken->rowCount();
                        }
                    }

                    // Повтор свежей операции после обновления не должен выполнить её заново.
                    if (!$isAuth && $row['idempotency_key'] !== '' && $response !== '' && $response !== 'null'
                        && (int)$row['status'] < 400 && (int)$row['createdon'] > $now - 86400
                    ) {
                        $key = \MxApi\Core\Middleware\IdempotencyMiddleware::storageKey(
                            $row['client_id'],
                            $row['user_id'],
                            (int)$row['user_id'] > 0 ? '' : $row['ip'],
                            $row['endpoint'],
                            $row['context'],
                            $row['idempotency_key']
                        );
                        $move->execute([
                            \MxApi\Core\Security\SqlGuardStore::hashKey($key),
                            (int)$row['status'],
                            $response,
                            (int)$row['createdon'],
                            (int)$row['createdon'] + 86400,
                        ]);
                        $moved += $move->rowCount();
                    }

                    $request = json_decode((string)$row['request_summary'], true);
                    $masked = null;
                    if (is_array($request)) {
                        $masked = json_encode($isAuth
                            ? \MxApi\Core\Security\SecretMask::only($request, ['grant_type', 'scope', 'client_id', 'username'])
                            : \MxApi\Core\Security\SecretMask::mask($request), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    }
                    if ($row['response_summary'] !== null || (is_array($request) && json_decode($masked, true) != $request)) {
                        $clean->execute([$masked, $lastId]);
                        $cleaned++;
                    }
                }
            }

            if ($cleaned > 0 || $revoked > 0) {
                $modx->log(modX::LOG_LEVEL_INFO, '[mxapi] Журнал: записей обработано ' . $cleaned
                    . ', ключей повтора перенесено ' . $moved . ', токенов отозвано ' . $revoked . '.');
            }
            break;

        case xPDOTransport::ACTION_UNINSTALL:
            break;
    }
}

return true;
