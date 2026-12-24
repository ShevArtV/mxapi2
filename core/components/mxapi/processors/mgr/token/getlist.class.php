<?php
/**
 * Действующие токены пользователя: выданные клиентам и по паролю.
 */

require_once dirname(__DIR__) . '/client/base.php';

class mxApiTokenGetListProcessor extends mxApiClientBaseProcessor
{
    public function process()
    {
        $criteria = $this->liveTokenCriteria(['user_id' => (int)$this->user->get('id')]);
        $total = $this->modx->getCount('mxApiToken', $criteria);

        $query = $this->modx->newQuery('mxApiToken');
        $query->where($criteria);
        $query->sortby('createdon', 'DESC');
        $query->limit(min(100, max(1, (int)$this->getProperty('limit', 20))), max(0, (int)$this->getProperty('start', 0)));

        $names = [];
        foreach ($this->modx->getCollection('mxApiClient', ['user_id' => (int)$this->user->get('id')]) as $client) {
            $names[(int)$client->get('id')] = $client->get('name');
        }

        $rows = [];
        foreach ($this->modx->getCollection('mxApiToken', $query) as $token) {
            $clientId = (int)$token->get('client_id');
            $scopes = $token->get('scopes');
            $rows[] = [
                'id' => (int)$token->get('id'),
                'client_id' => $clientId,
                'source' => $clientId === 0
                    ? $this->modx->lexicon('mxapi_token_password')
                    : (isset($names[$clientId]) ? $names[$clientId] : '#' . $clientId),
                'scopes_text' => is_array($scopes) ? implode(', ', $scopes) : '',
                'ip' => $token->get('ip'),
                'user_agent' => $token->get('user_agent'),
                'createdon_text' => $this->formatTime($token->get('createdon')),
                'last_usedon_text' => $this->formatTime($token->get('last_usedon')),
                'expireson_text' => (int)$token->get('expireson') === 0
                    ? $this->modx->lexicon('mxapi_client_ttl_never')
                    : $this->formatTime($token->get('expireson')),
            ];
        }

        return $this->outputArray($rows, $total);
    }

    /**
     * @param int $time
     * @return string
     */
    private function formatTime($time)
    {
        return (int)$time > 0 ? date('d.m.Y H:i', (int)$time) : '';
    }
}

return 'mxApiTokenGetListProcessor';
