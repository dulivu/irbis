<?php

function _define_env(string $name, mixed $default): void
{
    if (!defined($name)) {
        define($name, $_ENV[$name] ?? getenv($name) ?: $default);
    }
}

// si se toca puede causar comportamientos inesperados
_define_env("BASE_PATH", rtrim(getcwd(), DIRECTORY_SEPARATOR));
_define_env("STATE_FILE", 'state.ini');
_define_env("DEBUG_MODE", false);
// configurables
_define_env("CRYPT_KEY", 'irbis123');
_define_env("CRYPT_METHOD", 'AES-256-CBC');
_define_env("DATABASE_DSN", 'sqlite:database.db3');
_define_env("DATABASE_USER", '');
_define_env("DATABASE_PASS", '');
