<?php
/**
 * Отзыв токена пользователя; id = 0 — отзыв всех его токенов.
 */

require_once dirname(__DIR__) . '/client/base.php';

class mxApiTokenRevokeProcessor extends mxApiClientBaseProcessor
{
    public function process()
    {
        // user_id в условии обязателен: чужой токен по id не отзывается.
        $criteria = ['user_id' => (int)$this->user->get('id'), 'revokedon' => 0];
        $id = (int)$this->getProperty('id');
        if ($id > 0) {
            $criteria['id'] = $id;
        } elseif (!$this->getProperty('all')) {
            return $this->failure($this->modx->lexicon('mxapi_token_err_nf'));
        }

        $count = $this->revokeTokens($criteria);
        if ($id > 0 && $count === 0) {
            return $this->failure($this->modx->lexicon('mxapi_token_err_nf'));
        }

        return $this->success('', ['revoked' => $count]);
    }
}

return 'mxApiTokenRevokeProcessor';
