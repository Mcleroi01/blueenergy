<?php


/**
 * PHP Autoloader Class.
 *
 * @author   Malik Umer Farooq <lablnet01@gmail.com>
 * @author-profile https://www.facebook.com/malikumerfarooq01/
 *
 * @license MIT
 *
 * @link    https://github.com/Lablnet/PHP-Auto-loader-CLass
 */
class Autoloader
{
    //Default extension for files
    private static $extension = '.php';

    //for setting path
    private static $path = '/';

    /**
     * Load the files.
     *
     * @param $path => folder
     *
     * @return bool | mix-data
     */
    public static function Load($path)
    {
        if (isset($path) && !empty($path)) {
            self::$path = $path.'/';

            spl_autoload_register(

                function ($file) {
                    $file = str_replace('\\', DIRECTORY_SEPARATOR, $file);

                    // Une bibliothèque peut demander si une classe facultative existe (class_exists)
                    $file = Autoloader::$path.$file.Autoloader::$extension;
                    if (is_file($file)) {
                        require_once $file;
                    }
                }
            );
        } else {
            return false;
        }
    }
}
