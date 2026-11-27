<?php

/*
|--------------------------------------------------------------------------
| Autoloader
|--------------------------------------------------------------------------
|
*/
function irbis_loader (string $base = '') 
{
    spl_autoload_register(function ($k) use ($base) {
        $s = DIRECTORY_SEPARATOR;
        $base = str_replace(['\\','/'], $s, $base).$s;
        $path = implode($s, explode('\\', $k)).'.php';
        $file = BASE_PATH.$base.$path;
        if (file_exists($file)) require_once($file);
    });
}

/*
|--------------------------------------------------------------------------
| Herramientas; arreglos
|--------------------------------------------------------------------------
*/
function is_assoc($_array): bool 
{ 
    if ( !is_array($_array) || empty($_array) )
        return false;
    $keys = array_keys($_array);
    return array_keys($keys) !== $keys;
}

function array_pull(array &$array, string|int $key): mixed
{
    if (!array_key_exists($key, $array)) {
        return null;
    }

    $value = $array[$key];
    unset($array[$key]);

    return $value;
}

function array_get(array $array, string $path, $default = null, string $separator = '.')
{
    $keys = explode($separator, $path);

    foreach ($keys as $key) {
        if (!is_array($array) || !array_key_exists($key, $array)) {
            return $default;
        }
        $array = $array[$key];
    }

    return $array;
}

function array_set(array &$array, string $path, $value, string $separator = '.')
{
    $keys = explode($separator, $path);
    $current = &$array;

    foreach ($keys as $key) {
        if (!isset($current[$key]) || !is_array($current[$key])) {
            $current[$key] = [];
        }
        $current = &$current[$key];
    }

    $current = $value;
}

function array_unset(array &$array, string $path, string $separator = '.'): bool
{
    $keys = explode($separator, $path);
    $current = &$array;

    foreach ($keys as $i => $key) {
        if (!is_array($current) || !array_key_exists($key, $current)) {
            return false;
        }

        if ($i === count($keys) - 1) {
            unset($current[$key]);
            return true;
        }

        $current = &$current[$key];
    }

    return false;
}

if (!function_exists('array_any')) {
    function array_any(array $array, ?callable $callback = null): bool 
    {
        if ($callback === null) {
            foreach ($array as $value) {
                if ($value) return true;
            }
        } else {
            foreach ($array as $value) {
                if ($callback($value)) return true;
            }
        }
        return false;
    }
}

if (!function_exists('array_all')) {
    function array_all(array $array, ?callable $callback = null): bool 
    {
        if ($callback === null) {
            foreach ($array as $value) {
                if (!$value) {
                    return false;
                }
            }
        } else {
            foreach ($array as $value) {
                if (!$callback($value)) {
                    return false;
                }
            }
        }

        return true;
    }
}


/*
|--------------------------------------------------------------------------
| Herramientas; cadenas de texto
|--------------------------------------------------------------------------
*/
function str_concat(...$strings): string 
{
    return implode('', array_map('strval', $strings));
}

function str_quote(string $string, string $quote = ''): string
{
    if ($quote === '') {
        $quote = $GLOBALS['DEFAULT_QUOTE'] ?? '"';
    }

    // En SQL Server, los identificadores entre corchetes escapan ] como ]]
    if ($quote === '[') {
        return '[' . str_replace(']', ']]', $string) . ']';
    }

    // Para delimitadores simétricos: "..." o `...`
    return $quote . str_replace($quote, $quote . $quote, $string) . $quote;
}

function str_dot_quote(string $string, string $prefix = ''): string
{
    if ($prefix !== '' && !str_contains($string, '.')) {
        $string = $prefix . '.' . $string;
    }

    return implode('.', array_map(
        fn($part) => $part === '*' ? '*' : str_quote($part),
        explode('.', $string)
    ));
}

function str_token(int $length = 16): string 
{
    if ($length < 1) {
        throw new InvalidArgumentException('Length must be greater than zero.');
    }

    $bytes = (int) ceil($length / 2);

    return substr(
        bin2hex(random_bytes($bytes)),
        0,
        $length
    );
}

function str_encrypt(string $cadena): string 
{
    $ivLength = openssl_cipher_iv_length(CRYPT_METHOD);
    $iv = random_bytes($ivLength);

    $ciphertext = openssl_encrypt(
        $cadena,
        CRYPT_METHOD,
        CRYPT_KEY,
        OPENSSL_RAW_DATA,
        $iv
    );

    if ($ciphertext === false) {
        throw new RuntimeException('Encryption failed');
    }

    return base64_encode($iv . $ciphertext);
}
 
function str_decrypt(string $cadena): string 
{
    $data = base64_decode($cadena, true);

    if ($data === false) {
        throw new InvalidArgumentException('Invalid base64');
    }

    $ivLength = openssl_cipher_iv_length(CRYPT_METHOD);

    if (strlen($data) < $ivLength) {
        throw new InvalidArgumentException('Invalid payload');
    }

    $iv = substr($data, 0, $ivLength);
    $ciphertext = substr($data, $ivLength);

    $plaintext = openssl_decrypt(
        $ciphertext,
        CRYPT_METHOD,
        CRYPT_KEY,
        OPENSSL_RAW_DATA,
        $iv
    );

    if ($plaintext === false) {
        throw new RuntimeException('Decryption failed');
    }

    return $plaintext;
}

function str_camel_to_snake(string $string): string
{
    $string = preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $string) ?? $string;
    $string = preg_replace('/([A-Z]+)([A-Z][a-z])/', '$1_$2', $string) ?? $string;

    return strtolower($string);
}

function str_snake_to_camel(string $string): string 
{
    $string = str_replace(' ', '', ucwords(str_replace('_', ' ', $string)));
    return lcfirst($string);
}

function str_snake_to_phrase(string $string): string
{
    $string = str_replace('_', ' ', $string);
    return ucfirst($string);
}

if (!function_exists("str_starts_with")) {
    function str_starts_with (string $string, string $startString): bool
    {
        return $startString === '' || strncmp($string, $startString, strlen($startString)) === 0;
    }
}

if (!function_exists("str_ends_with")) {
    function str_ends_with (string $string, string $endString): bool
    {
        if ($endString === '') {
            return true;
        }

        return substr($string, -strlen($endString)) === $endString;
    }
}

if (!function_exists("str_contains")) {
    function str_contains(string $haystack, string $needle): bool 
    {
        return $needle === '' || mb_strpos($haystack, $needle) !== false;
    }
}

function str_slug(string $string): string
{
    $string = strtr(mb_strtolower($string), array_combine(
        ['á', 'à', 'ä', 'â', 'é', 'è', 'ë', 'ê', 'í', 'ì', 'ï', 'î', 'ó', 'ò', 'ö', 'ô', 'ú', 'ù', 'ü', 'û', 'ñ', 'ç'],
        ['a', 'a', 'a', 'a', 'e', 'e', 'e', 'e', 'i', 'i', 'i', 'i', 'o', 'o', 'o', 'o', 'u', 'u', 'u', 'u', 'n', 'c']
    ));
    $string = preg_replace('/[^a-z0-9]+/', '-', $string);
    return trim($string, '-');
}

function str_uuid(): string
{
    $data = random_bytes(16);

    $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
    $data[8] = chr(ord($data[8]) & 0x3f | 0x80);

    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

/*
|--------------------------------------------------------------------------
| Herramientas; números
|--------------------------------------------------------------------------
*/
function num_is_int($value): bool
{
    return filter_var($value, FILTER_VALIDATE_INT) !== false;
}

function num_is_float($value): bool
{
    return filter_var($value, FILTER_VALIDATE_FLOAT) !== false;
}

function num_format(float $value, int $decimals = 2): string
{
    return number_format($value, $decimals, '.', '');
}

function num_percent(float $value, float $total): float
{
    if ($total == 0) {
        return 0;
    }

    return ($value / $total) * 100;
}