<?php
/**
 * Перевыпуск секрета клиента.
 *
 * Выданные по прежнему секрету токены отзываются вместе с ним. Плановая
 * ротация без остановки интеграции — revoke_tokens = 0.
 */

require_once dirname(__FILE__) . '/base.php';

class mxApiClientRegenerateProcessor extends mxApiClientBaseProcessor
{
    public function process()
    {
        $client = $this->getClient();
        if (!$client) {
            return $this->failure($this->modx->lexicon('mxapi_client_err_nf'));
        }

        $secret = \MxApi\Core\Auth\ClientSecret::generateSecret();
        $client->fromArray([
            'secret_hash' => \MxApi\Core\Auth\ClientSecret::hash($secret),
            'editedon' => time(),
        ]);

        if (!$client->save()) {
            return $this->failure($this->modx->lexicon('mxapi_client_err_save'));
        }

        $revoked = 0;
        if ((bool)$this->getProperty('revoke_tokens', true)) {
            $revoked = $this->revokeTokens(['client_id' => (int)$client->get('id')]);
        }

        $row = $this->clientToArray($client);
        $row['client_secret'] = $secret;
        $row['revoked_tokens'] = $revoked;

        return $this->success('', $row);
    }
}

return 'mxApiClientRegenerateProcessor';
