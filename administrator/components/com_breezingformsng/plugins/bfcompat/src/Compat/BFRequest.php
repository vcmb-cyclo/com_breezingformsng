<?php
/**
 *
 * @copyright   Copyright (C) 2005 - 2020 Open Source Matters, Inc. All rights reserved.
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die('Direct Access to this location is not allowed.');

use Joomla\CMS\Factory;
use Joomla\CMS\Filter\InputFilter;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Session\Session;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/**
 * Create the request global object
 */
$GLOBALS['_BFREQUEST'] = array();

/**
 * Set the available masks for cleaning variables
 */
const BFREQUEST_NOTRIM = 1;
const BFREQUEST_ALLOWRAW = 2;
const BFREQUEST_ALLOWHTML = 4;

/**
 * BFRequest Class
 *
 * This class serves to provide the Joomla Platform with a common interface to access
 * request variables.  This includes $_POST, $_GET, and naturally $_REQUEST.  Variables
 * can be passed through an input filter to avoid injection or returned raw.
 *
 * Not a Joomla-version compatibility shim: kept as the BreezingForms legacy
 * API surface so PHP stored in the database (facileforms_pieces.code,
 * forms.piece*code) can keep calling BFRequest::* directly.
 *
 * @since       1.5
 * #deprecated  1.7 Get the Joomla\CMS\Input\Input object from the application instead
 */
class BFRequest
{
    /**
     * Gets the full request path.
     *
     * @return  string
     *
     * @since   1.5
     * #deprecated  1.7
     */
    public static function getUri()
    {
        $uri = Uri::getInstance();

        return $uri->toString(array('path', 'query'));
    }

    /**
     * Gets the request method.
     *
     * @return  string
     *
     * @since   1.5
     * #deprecated  1.7 Use Joomla\CMS\Input\Input::getMethod() instead
     */
    public static function getMethod()
    {
        return strtoupper(Cast::string($_SERVER['REQUEST_METHOD']));
    }

    /**
     * What getVar() and setVar() remember of one request variable.
     *
     * @return array<string, mixed>
     */
    private static function entry(int|string $name): array
    {
        $registry = $GLOBALS['_BFREQUEST'] ?? null;
        $entry = is_array($registry) ? ($registry[$name] ?? null) : null;

        /** @var array<string, mixed> */
        return is_array($entry) ? $entry : [];
    }

    private static function remember(int|string $name, string $key, mixed $value): void
    {
        $registry = is_array($GLOBALS['_BFREQUEST'] ?? null) ? $GLOBALS['_BFREQUEST'] : [];
        $entry = self::entry($name);
        $entry[$key] = $value;
        $registry[$name] = $entry;
        $GLOBALS['_BFREQUEST'] = $registry;
    }

    private static function forget(int|string $name): void
    {
        $registry = is_array($GLOBALS['_BFREQUEST'] ?? null) ? $GLOBALS['_BFREQUEST'] : [];
        $registry[$name] = [];
        $GLOBALS['_BFREQUEST'] = $registry;
    }

    /**
     * Fetches and returns a given variable.
     *
     * The default behaviour is fetching variables depending on the
     * current request method: GET and HEAD will result in returning
     * an entry from $_GET, POST and PUT will result in returning an
     * entry from $_POST.
     *
     * You can force the source by setting the $hash parameter:
     *
     * post    $_POST
     * get     $_GET
     * files   $_FILES
     * cookie  $_COOKIE
     * env     $_ENV
     * server  $_SERVER
     * method  via current $_SERVER['REQUEST_METHOD']
     * default $_REQUEST
     *
     * @param   string   $name     Variable name.
     * @param   mixed    $default  Default value if the variable does not exist.
     * @param   string   $hash     Where the var should come from (POST, GET, FILES, COOKIE, METHOD).
     * @param   string   $type     Return type for the variable, for valid values see {@link InputFilter::clean()}.
     * @param   integer  $mask     Filter mask for the variable.
     *
     * @return  mixed  Requested variable.
     *
     * @since   1.5
     * #deprecated  1.7  Use Joomla\CMS\Input\Input::get()
     */
    public static function getVar($name, $default = null, $hash = 'default', $type = 'none', $mask = 0)
    {
        // Ensure hash and type are uppercase
        $hash = strtoupper($hash);

        if ($hash === 'METHOD') {
            $hash = strtoupper(Cast::string($_SERVER['REQUEST_METHOD']));
        }

        $type = strtoupper($type);
        $sig = $hash . $type . $mask;

        // Get the input hash
        switch ($hash) {
            case 'GET':
                $input = &$_GET;
                break;
            case 'POST':
                $input = &$_POST;
                break;
            case 'FILES':
                $input = &$_FILES;
                break;
            case 'COOKIE':
                $input = &$_COOKIE;
                break;
            case 'ENV':
                $input = &$_ENV;
                break;
            case 'SERVER':
                $input = &$_SERVER;
                break;
            default:
                $input = &$_REQUEST;
                $hash = 'REQUEST';
                break;
        }

        $entry = self::entry($name);
        if (($entry['SET.' . $hash] ?? null) === true) {
            // Get the variable from the input hash
            $var = isset($input[$name]) ? $input[$name] : $default;
            $var = self::_cleanVar($var, $mask, $type);
        } elseif (!isset($entry[$sig])) {
            if (isset($input[$name])) {
                // Get the variable from the input hash and clean it
                $var = self::_cleanVar($input[$name], $mask, $type);

                self::remember($name, $sig, $var);
            } elseif ($default !== null) {
                // Clean the default value
                $var = self::_cleanVar($default, $mask, $type);
            } else {
                $var = $default;
            }
        } else {
            $var = $entry[$sig];
        }

        return $var;
    }

    /**
     * Fetches and returns a given filtered variable. The integer
     * filter will allow only digits and the - sign to be returned. This is currently
     * only a proxy function for getVar().
     *
     * See getVar() for more in-depth documentation on the parameters.
     *
     * @param   string   $name     Variable name.
     * @param   integer  $default  Default value if the variable does not exist.
     * @param   string   $hash     Where the var should come from (POST, GET, FILES, COOKIE, METHOD).
     *
     * @return  integer  Requested variable.
     *
     * @since   1.5
     * #deprecated  1.7
     */
    public static function getInt($name, $default = 0, $hash = 'default')
    {
        return Cast::int(self::getVar($name, $default, $hash, 'int'));
    }

    /**
     * Fetches and returns a given filtered variable. The unsigned integer
     * filter will allow only digits to be returned. This is currently
     * only a proxy function for getVar().
     *
     * See getVar() for more in-depth documentation on the parameters.
     *
     * @param   string   $name     Variable name.
     * @param   integer  $default  Default value if the variable does not exist.
     * @param   string   $hash     Where the var should come from (POST, GET, FILES, COOKIE, METHOD).
     *
     * @return  integer  Requested variable.
     *
     * @since   1.7
     * #deprecated  1.7
     */
    public static function getUInt($name, $default = 0, $hash = 'default')
    {
        return Cast::int(self::getVar($name, $default, $hash, 'uint'));
    }

    /**
     * Fetches and returns a given filtered variable.  The float
     * filter only allows digits and periods.  This is currently
     * only a proxy function for getVar().
     *
     * See getVar() for more in-depth documentation on the parameters.
     *
     * @param   string  $name     Variable name.
     * @param   float   $default  Default value if the variable does not exist.
     * @param   string  $hash     Where the var should come from (POST, GET, FILES, COOKIE, METHOD).
     *
     * @return  float  Requested variable.
     *
     * @since   1.5
     * #deprecated  1.7
     */
    public static function getFloat($name, $default = 0.0, $hash = 'default')
    {
        return Cast::float(self::getVar($name, $default, $hash, 'float'));
    }

    /**
     * Fetches and returns a given filtered variable. The bool
     * filter will only return true/false bool values. This is
     * currently only a proxy function for getVar().
     *
     * See getVar() for more in-depth documentation on the parameters.
     *
     * @param   string   $name     Variable name.
     * @param   boolean  $default  Default value if the variable does not exist.
     * @param   string   $hash     Where the var should come from (POST, GET, FILES, COOKIE, METHOD).
     *
     * @return  boolean  Requested variable.
     *
     * @since   1.5
     * #deprecated  1.7
     */
    public static function getBool($name, $default = false, $hash = 'default')
    {
        return (bool) self::getVar($name, $default, $hash, 'bool');
    }

    /**
     * Fetches and returns a given filtered variable. The word
     * filter only allows the characters [A-Za-z_]. This is currently
     * only a proxy function for getVar().
     *
     * See getVar() for more in-depth documentation on the parameters.
     *
     * @param   string  $name     Variable name.
     * @param   string  $default  Default value if the variable does not exist.
     * @param   string  $hash     Where the var should come from (POST, GET, FILES, COOKIE, METHOD).
     *
     * @return  string  Requested variable.
     *
     * @since   1.5
     * #deprecated  1.7
     */
    public static function getWord($name, $default = '', $hash = 'default')
    {
        return Cast::string(self::getVar($name, $default, $hash, 'word'));
    }

    /**
     * Cmd (Word and Integer) filter
     *
     * Fetches and returns a given filtered variable. The cmd
     * filter only allows the characters [A-Za-z0-9.-_]. This is
     * currently only a proxy function for getVar().
     *
     * See getVar() for more in-depth documentation on the parameters.
     *
     * @param   string  $name     Variable name
     * @param   string  $default  Default value if the variable does not exist
     * @param   string  $hash     Where the var should come from (POST, GET, FILES, COOKIE, METHOD)
     *
     * @return  string  Requested variable
     *
     * @since   1.5
     * #deprecated  1.7
     */
    public static function getCmd($name, $default = '', $hash = 'default')
    {
        return Cast::string(self::getVar($name, $default, $hash, 'cmd'));
    }

    /**
     * Fetches and returns a given filtered variable. The string
     * filter deletes 'bad' HTML code, if not overridden by the mask.
     * This is currently only a proxy function for getVar().
     *
     * See getVar() for more in-depth documentation on the parameters.
     *
     * @param   string   $name     Variable name
     * @param   string   $default  Default value if the variable does not exist
     * @param   string   $hash     Where the var should come from (POST, GET, FILES, COOKIE, METHOD)
     * @param   integer  $mask     Filter mask for the variable
     *
     * @return  string   Requested variable
     *
     * @since   1.5
     * #deprecated  1.7
     */
    public static function getString($name, $default = '', $hash = 'default', $mask = 0)
    {
        // Cast to string, in case BFREQUEST_ALLOWRAW was specified for mask
        return Cast::string(self::getVar($name, $default, $hash, 'string', $mask));
    }

    /**
     * Set a variable in one of the request variables.
     *
     * @param   string   $name       Name
     * @param   mixed    $value      Value
     * @param   string   $hash       Hash
     * @param   boolean  $overwrite  Boolean
     *
     * @return  mixed    Previous value
     *
     * @since   1.5
     * #deprecated  1.7
     */
    public static function setVar($name, $value = null, $hash = 'method', $overwrite = true)
    {
        // If overwrite is true, makes sure the variable hasn't been set yet
        if (!$overwrite && array_key_exists($name, $_REQUEST)) {
            return $_REQUEST[$name];
        }

        // Clean global request var
        self::forget($name);

        // Get the request hash value
        $hash = strtoupper($hash);

        if ($hash === 'METHOD') {
            $hash = strtoupper(Cast::string($_SERVER['REQUEST_METHOD']));
        }

        $previous = array_key_exists($name, $_REQUEST) ? $_REQUEST[$name] : null;

        switch ($hash) {
            case 'GET':
                $_GET[$name] = $value;
                $_REQUEST[$name] = $value;
                break;
            case 'POST':
                $_POST[$name] = $value;
                $_REQUEST[$name] = $value;
                break;
            case 'COOKIE':
                $_COOKIE[$name] = $value;
                $_REQUEST[$name] = $value;
                break;
            case 'FILES':
                $_FILES[$name] = $value;
                break;
            case 'ENV':
                $_ENV[$name] = $value;
                break;
            case 'SERVER':
                $_SERVER[$name] = $value;
                break;
        }

        // Mark this variable as 'SET'
        self::remember($name, 'SET.' . $hash, true);
        self::remember($name, 'SET.REQUEST', true);

        return $previous;
    }

    /**
     * Fetches and returns a request array.
     *
     * The default behaviour is fetching variables depending on the
     * current request method: GET and HEAD will result in returning
     * $_GET, POST and PUT will result in returning $_POST.
     *
     * You can force the source by setting the $hash parameter:
     *
     * post     $_POST
     * get      $_GET
     * files    $_FILES
     * cookie   $_COOKIE
     * env      $_ENV
     * server   $_SERVER
     * method   via current $_SERVER['REQUEST_METHOD']
     * default  $_REQUEST
     *
     * @param   string   $hash  to get (POST, GET, FILES, METHOD).
     * @param   integer  $mask  Filter mask for the variable.
     *
     * @return  mixed    Request hash.
     *
     * @since   1.5
     * #deprecated  1.7  Use Joomla\CMS\Input\Input::get()
     * @see     Joomla\CMS\Input\Input
     */
    public static function get($hash = 'default', $mask = 0)
    {
        $hash = strtoupper($hash);

        if ($hash === 'METHOD') {
            $hash = strtoupper(Cast::string($_SERVER['REQUEST_METHOD']));
        }

        switch ($hash) {
            case 'GET':
                $input = $_GET;
                break;

            case 'POST':
                $input = $_POST;
                break;

            case 'FILES':
                $input = $_FILES;
                break;

            case 'COOKIE':
                $input = $_COOKIE;
                break;

            case 'ENV':
                $input = &$_ENV;
                break;

            case 'SERVER':
                $input = &$_SERVER;
                break;

            default:
                $input = $_REQUEST;
                break;
        }

        return self::_cleanVar($input, $mask);
    }

    /**
     * Sets a request variable.
     *
     * @param   array<array-key, mixed> $array  An associative array of key-value pairs.
     * @param   string   $hash       The request variable to set (POST, GET, FILES, METHOD).
     * @param   boolean  $overwrite  If true and an existing key is found, the value is overwritten, otherwise it is ignored.
     *
     * @return  void
     *
     * @since   1.5
     * #deprecated  1.7  Use Joomla\CMS\Input\Input::set()
     */
    public static function set($array, $hash = 'default', $overwrite = true)
    {
        foreach ($array as $key => $value) {
            self::setVar($key, $value, $hash, $overwrite);
        }
    }

    /**
     * Checks for a form token in the request.
     *
     * Use in conjunction with HTMLHelper::_('form.token').
     *
     * @param   string  $method  The request method in which to look for the token key.
     *
     * @return  boolean  True if found and valid, false otherwise.
     *
     * @since   1.5
     * #deprecated  1.7 Use Session::checkToken() instead. Note that 'default' has to become 'request'.
     */
    public static function checkToken($method = 'post')
    {
        if ($method === 'default') {
            $method = 'request';
        }

        return Session::checkToken($method);
    }

    /**
     * Clean up an input variable.
     *
     * @param   mixed    $var   The input variable.
     * @param   integer  $mask  Filter bit mask.
     *                           1 = no trim: If this flag is cleared and the input is a string, the string will have leading and trailing
     *                               whitespace trimmed.
     *                           2 = allow_raw: If set, no more filtering is performed, higher bits are ignored.
     *                           4 = allow_html: HTML is allowed, but passed through a safe HTML filter first. If set, no more filtering
     *                               is performed. If no bits other than the 1 bit is set, a strict filter is applied.
     * @param   string   $type  The variable type {@see InputFilter::clean()}.
     *
     * @return  mixed  Same as $var
     *
     * @since   1.5
     * #deprecated  1.7
     */
    protected static function _cleanVar($var, $mask = 0, $type = null)
    {
        $mask = (int) $mask;

        // If the no trim flag is not set, trim the variable
        if (!($mask & 1) && is_string($var)) {
            $var = trim($var);
        }

        // Now we handle input filtering
        if ($mask & 2) {

            // If the allow raw flag is set, do not modify the variable
        } elseif ($mask & 4) {
            // If the allow HTML flag is set, apply a safe HTML filter to the variable
            $safeHtmlFilter = InputFilter::getInstance(array(), array(), 1, 1);
            $var = $safeHtmlFilter->clean($var, $type ?? '');
        } else {
            // Since no allow flags were set, we will apply the most strict filter to the variable
            // $tags, $attr, $tag_method, $attr_method, $xss_auto use defaults.
            $noHtmlFilter = InputFilter::getInstance();
            $var = $noHtmlFilter->clean($var, $type ?? '');
        }

        return $var;
    }
}

$bf_request = Factory::getApplication()->getInput()->getArray();
foreach ($bf_request as $bf_request_item_key => $bf_request_item_value) {
    BFRequest::setVar($bf_request_item_key, $bf_request_item_value);
}
