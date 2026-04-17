<?php

namespace MonolyticsWordPress;

final class Autoloader
{
    public static function register()
    {
        spl_autoload_register(
            static function ($class_name) {
                $prefix = __NAMESPACE__ . '\\';

                if (strpos($class_name, $prefix) !== 0) {
                    return;
                }

                $relative_class = substr($class_name, strlen($prefix));
                $relative_path = str_replace('\\', '/', $relative_class) . '.php';
                $file_path = __DIR__ . '/' . $relative_path;

                if (is_readable($file_path)) {
                    require_once $file_path;
                }
            }
        );
    }
}
