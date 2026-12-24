# mxApi: правила для агента

- Требования к поведению — `openspec/specs/<capability>/spec.md`. Смена поведения
  оформляется change в `openspec/changes/<id>/`, перед слиянием — `openspec archive`
  и `openspec validate --all --strict --no-interactive`.
- `core/components/mxapi/src/Core` и `src/Endpoint` побайтово одинаковы в линиях
  MODX 2 и MODX 3. Правка вносится в обе, затем
  `MXAPI_UPDATE_CONTRACT=1 vendor/bin/phpunit`.
- Репозиторий публичный: в коммитах, changelog и спеках — только что изменилось.
