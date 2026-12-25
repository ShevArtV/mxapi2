<?php

namespace MxApi\Tests\Fake;

/**
 * Сайт с одним плагином: хватает валидатору и резолверу пакета.
 */
class PluginSite
{
    public $name;
    public $disabled;
    public $saves = true;
    private $options = [];

    public function __construct(string $name, int $disabled)
    {
        $this->name = $name;
        $this->disabled = $disabled;
    }

    public function getOption($key)
    {
        return $this->options[$key] ?? null;
    }

    public function setOption($key, $value)
    {
        $this->options[$key] = $value;
    }

    public function getCount($class, array $where)
    {
        return (int) ($class === 'modPlugin' && $where === ['name' => $this->name, 'disabled' => $this->disabled]);
    }

    public function getObject($class, array $where)
    {
        return $class === 'modPlugin' && $where === ['name' => $this->name] ? $this : null;
    }

    public function set($field, $value)
    {
        $this->$field = $value;
    }

    public function save()
    {
        return $this->saves;
    }
}
