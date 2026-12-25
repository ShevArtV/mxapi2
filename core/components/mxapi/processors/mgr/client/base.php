<?php
/**
 * Общая часть процессоров клиентов интеграции.
 *
 * Файл называется base.php, а не base.class.php, намеренно: MODX ищет
 * процессор по имени файла, и base.class.php был бы вызываемым «процессором»
 * с абстрактным классом внутри.
 *
 * Проверяются ДВА права, и оба обязательны.
 *
 * `mxapi_clients` — право пакета: управление клиентами это выпуск ключей
 * доступа к API, и оно не должно доставаться вместе с просмотром каталога
 * (`mxapi_view`).
 *
 * `save_user` остаётся рядом: клиент выпускает токен, действующий ОТ ИМЕНИ
 * выбранного пользователя. Кто может править учётку, тот и так может сменить
 * ей пароль и выпустить токен грантом password; без этой проверки
 * `mxapi_clients` стало бы способом поднять себе привилегии до чужих.
 */

abstract class mxApiClientBaseProcessor extends modProcessor
{
    /** @var string Право пакета: управление клиентами = выпуск ключей доступа. */
    public $permission = 'mxapi_clients';

    /** @var string Право менеджера: выдача кредов равносильна правке учётки. */
    public $userPermission = 'save_user';

    /** @var modUser Пользователь, которому принадлежат клиенты. */
    protected $user;

    /** @var MxApi\Platform\Modx2\Modx2Platform */
    protected $platform;

    /** @var MxApi\Core\Kernel */
    protected $kernel;

    /**
     * {@inheritdoc}
     */
    public function initialize()
    {
        // Явная проверка обязательна: modProcessor::checkPermissions() в ядре
        // возвращает true, а поле $permission читает только modObjectProcessor —
        // на одном свойстве процессор остался бы открытым.
        if (!$this->modx->hasPermission($this->permission)
            || !$this->modx->hasPermission($this->userPermission)) {
            return $this->modx->lexicon('access_denied');
        }

        $corePath = $this->modx->getOption('mxapi.core_path', null, MODX_CORE_PATH . 'components/mxapi/');
        $autoload = $corePath . 'vendor/autoload.php';
        if (!is_readable($autoload)) {
            return $this->modx->lexicon('mxapi_err_no_vendor');
        }
        require_once $autoload;

        $this->platform = new \MxApi\Platform\Modx2\Modx2Platform($this->modx);
        $this->kernel = \MxApi\Bootstrap::createKernel($this->modx);

        return $this->initializeUser();
    }

    /**
     * Целевой пользователь: клиенты всегда принадлежат кому-то конкретному, и
     * запрос без него бессмыслен.
     *
     * @return bool|string
     */
    protected function initializeUser()
    {
        $userId = (int)$this->getProperty('user_id');
        if ($userId < 1) {
            return $this->modx->lexicon('mxapi_client_err_user_ns');
        }

        /** @var modUser $user */
        $user = $this->modx->getObject('modUser', ['id' => $userId]);
        if (!$user) {
            return $this->modx->lexicon('mxapi_client_err_user_nf');
        }

        // Учётными данными пользователя sudo распоряжается только sudo.
        if ($user->get('sudo') && !$this->modx->user->get('sudo')) {
            return $this->modx->lexicon('access_denied');
        }

        $this->user = $user;

        return true;
    }

    /**
     * Scope, которые вообще существуют на этом сайте: живой реестр эндпоинтов,
     * а не отдельный список. Ключ — scope, значение — право и источник.
     *
     * @return array
     */
    protected function scopeMap()
    {
        $map = [];

        foreach ($this->kernel->getRegistry()->all() as $endpoint) {
            $metadata = $endpoint->getMetadata();
            $scope = $metadata->getScope();
            if ($scope === '') {
                // Эндпоинты без scope (выпуск токена) выдавать нечего.
                continue;
            }

            if (!isset($map[$scope])) {
                $map[$scope] = [
                    'scope' => $scope,
                    'permission' => $metadata->getPermission(),
                    'provider' => $metadata->getProvider(),
                    'endpoints' => [],
                ];
            }

            // Один scope обслуживает несколько эндпоинтов: показываем их
            // названия, иначе «orders.read» админу ничего не говорит.
            $map[$scope]['endpoints'][] = $metadata->getTitle() !== ''
                ? $metadata->getTitle()
                : $metadata->getId();
        }

        return $map;
    }

    /**
     * Scope, доступные целевому пользователю по правам MODX.
     *
     * Проверка идёт по правам ЦЕЛЕВОГО пользователя, а не текущего: креды
     * работают от его имени, и предлагать админу выдать то, чего у владельца
     * нет, — значит обещать доступ, который вернёт insufficient_permission на
     * первом же вызове.
     *
     * @return array Ключ — scope.
     */
    protected function allowedScopeMap()
    {
        $platformUser = $this->platform->findUserById($this->user->get('id'));
        if (!$platformUser) {
            return [];
        }

        $allowed = [];
        foreach ($this->scopeMap() as $scope => $row) {
            if ($row['permission'] === '' || $this->platform->checkPermission($platformUser, $row['permission'])) {
                $allowed[$scope] = $row;
            }
        }

        return $allowed;
    }

    /**
     * Разбор списка scope из запроса с проверкой по правам пользователя.
     *
     * @param mixed $raw JSON-массив, массив или строка через запятую/пробел.
     * @param string|null $error Сюда попадает текст ошибки.
     * @return array|null Нормализованный список либо null при ошибке.
     */
    protected function parseScopes($raw, &$error)
    {
        $error = '';

        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : preg_split('/[\s,]+/', trim($raw));
        }
        if (!is_array($raw)) {
            $raw = [];
        }

        $scopes = [];
        foreach ($raw as $scope) {
            $scope = trim((string)$scope);
            if ($scope !== '' && !in_array($scope, $scopes, true)) {
                // Один scope мог прийти дважды: в дереве он показан в каждой
                // группе, где его объявляет провайдер.
                $scopes[] = $scope;
            }
        }

        if (empty($scopes)) {
            $error = $this->modx->lexicon('mxapi_client_err_scopes_ns');

            return null;
        }

        $allowed = $this->allowedScopeMap();
        foreach ($scopes as $scope) {
            if (!isset($allowed[$scope])) {
                // Не различаем «нет такого scope» и «пользователю не положено»:
                // и то и другое означает, что выдавать его нельзя.
                $error = $this->modx->lexicon('mxapi_client_err_scope_na', ['scope' => $this->escape($scope)]);

                return null;
            }
        }

        return $scopes;
    }

    /**
     * TTL из запроса: 0 — общий из настроек, -1 — бессрочно, иначе не меньше
     * минуты.
     *
     * @param mixed $raw
     * @param string|null $error
     * @return int|null
     */
    protected function parseTokenTtl($raw, &$error)
    {
        $error = '';
        $ttl = (int)$raw;

        if ($ttl === \MxApi\Core\Auth\ClientRecord::TTL_NEVER) {
            return $ttl;
        }

        if ($ttl < 0) {
            $error = $this->modx->lexicon('mxapi_client_err_ttl');

            return null;
        }

        // Ядро всё равно поднимет значение до 60 (TokenService::createToken),
        // но молча сохранить 30 и выдавать токены на 60 — врать администратору.
        if ($ttl > 0 && $ttl < 60) {
            $error = $this->modx->lexicon('mxapi_client_err_ttl');

            return null;
        }

        return $ttl;
    }

    /**
     * Клиент этого пользователя по id из запроса.
     *
     * @return xPDOObject|null
     */
    protected function getClient()
    {
        $id = (int)$this->getProperty('id');
        if ($id < 1) {
            return null;
        }

        // user_id в условии обязателен: без него страница одного пользователя
        // правила бы клиентов другого, подставив чужой id.
        return $this->modx->getObject('mxApiClient', [
            'id' => $id,
            'user_id' => (int)$this->user->get('id'),
        ]);
    }

    /**
     * Строка клиента для грида. Секрета здесь нет и быть не может — в базе
     * лежит только хэш.
     *
     * @param xPDOObject $client
     * @return array
     */
    protected function clientToArray($client)
    {
        $row = $client->toArray();
        $scopes = $client->get('scopes');
        $scopes = is_array($scopes) ? $scopes : [];

        $row['scopes'] = $scopes;
        $row['scopes_text'] = implode(', ', $scopes);
        $row['active'] = (bool)$client->get('active');
        $row['createdon_text'] = $client->get('createdon')
            ? date('d.m.Y H:i', (int)$client->get('createdon'))
            : '';
        $row['token_ttl'] = (int)$client->get('token_ttl');
        // Сколько живых токенов сейчас выдано: администратору важно понимать,
        // что отключение клиента прямо сейчас кого-то отрежет.
        $row['tokens_active'] = $this->modx->getCount('mxApiToken', $this->liveTokenCriteria([
            'client_id' => (int)$client->get('id'),
        ]));

        $row['contexts'] = $this->listValue($client->get('contexts'));
        $row['contexts_text'] = implode(', ', $row['contexts']);
        $row['allowed_ips'] = $this->listValue($client->get('allowed_ips'));
        $row['allowed_ips_text'] = implode(', ', $row['allowed_ips']);
        $row['rate_limit'] = (int)$client->get('rate_limit');

        unset($row['secret_hash']);

        return $row;
    }

    /**
     * Отзыв неотозванных токенов по условию.
     *
     * @param array $criteria
     * @return int Сколько токенов отозвано.
     */
    protected function revokeTokens(array $criteria)
    {
        $now = time();
        $tokens = $this->modx->getCollection('mxApiToken', $criteria + ['revokedon' => 0]);

        $count = 0;
        foreach ($tokens as $token) {
            $token->set('revokedon', $now);
            if ($token->save()) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Условие «токен действует»: не отозван и не истёк. Ноль в expireson —
     * бессрочный токен, он тоже действует.
     *
     * @param array $criteria
     * @return array
     */
    protected function liveTokenCriteria(array $criteria)
    {
        $criteria['revokedon'] = 0;
        $criteria[] = ['expireson' => 0, 'OR:expireson:>' => time()];

        return $criteria;
    }

    /**
     * Ограничения клиента из запроса: адреса, контексты, частота.
     * Возвращаются только присланные поля; null — ошибка проверки.
     *
     * @param string|null $error
     * @return array|null
     */
    protected function parseRestrictions(&$error)
    {
        $error = '';
        $data = [];

        if ($this->getProperty('allowed_ips', null) !== null) {
            $data['allowed_ips'] = $this->listValue($this->getProperty('allowed_ips'));
            foreach ($data['allowed_ips'] as $ip) {
                if (!$this->isAddress($ip)) {
                    $error = $this->modx->lexicon('mxapi_client_err_ip', ['ip' => $this->escape($ip)]);

                    return null;
                }
            }
            // Поле строковое: список хранится через запятую.
            $data['allowed_ips'] = implode(',', $data['allowed_ips']);
        }

        if ($this->getProperty('contexts', null) !== null) {
            $data['contexts'] = $this->listValue($this->getProperty('contexts'));
            foreach ($data['contexts'] as $key) {
                if ($key !== '*' && !$this->modx->getCount('modContext', ['key' => $key])) {
                    $error = $this->modx->lexicon('mxapi_client_err_context', ['context' => $this->escape($key)]);

                    return null;
                }
            }
        }

        if ($this->getProperty('rate_limit', null) !== null) {
            $raw = trim((string)$this->getProperty('rate_limit'));
            if ($raw !== '' && !ctype_digit($raw)) {
                $error = $this->modx->lexicon('mxapi_client_err_rate');

                return null;
            }
            $data['rate_limit'] = (int)$raw;
        }

        return $data;
    }

    /**
     * @param string $value Адрес либо подсеть CIDR.
     * @return bool
     */
    private function isAddress($value)
    {
        $parts = explode('/', $value, 2);
        if (!filter_var($parts[0], FILTER_VALIDATE_IP)) {
            return false;
        }

        return !isset($parts[1])
            || (ctype_digit($parts[1]) && (int)$parts[1] <= (strpos($parts[0], ':') === false ? 32 : 128));
    }

    /**
     * Список из JSON, массива либо строки через запятую или перевод строки.
     *
     * @param mixed $raw
     * @return string[]
     */
    protected function listValue($raw)
    {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : preg_split('/[\s,;]+/', trim($raw));
        }
        if (!is_array($raw)) {
            return [];
        }

        $list = [];
        foreach ($raw as $value) {
            $value = is_scalar($value) ? trim((string)$value) : '';
            if ($value !== '' && !in_array($value, $list, true)) {
                $list[] = $value;
            }
        }

        return $list;
    }

    /**
     * @param string $value
     * @return string
     */
    protected function escape($value)
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}
