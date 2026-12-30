<?php

namespace oihana\controllers\helpers ;

use oihana\enums\http\Charset ;
use oihana\exceptions\http\Error400 ;

use Psr\Http\Message\ServerRequestInterface as Request ;

/**
 * Retrieves a single text from the HTTP request query string, and refuses several values or a text that is not written in UTF-8.
 *
 * A query string can turn any parameter into a list : `?sort[]=name` arrives as an array. A parameter that expects
 * one text cannot read it, and ignoring it would answer another request than the one that was sent.
 *
 * A text in another encoding (`?search=ch%EAne`, the « ê » of ISO-8859-1) cannot be read either : the functions of PHP that cut
 * a text give `false` on it, and the request would end on an error of the server.
 *
 * @param Request|null $request The PSR-7 server request instance. If `null`, no extraction is performed.
 * @param string       $name    The query parameter name or nested key path (e.g. `'page.number'`).
 *
 * @return string|null The text, or `null` when the parameter is absent.
 *
 * @throws Error400 If the parameter holds several values, or is not written in UTF-8.
 *
 * @example
 * ```php
 * // ?sort=-name
 * getQueryParamString( $request , 'sort' ) ; // '-name'
 *
 * // ?sort[]=name
 * getQueryParamString( $request , 'sort' ) ; // Error400 : The sort parameter takes a single value : write ?sort=…, without brackets.
 *
 * // ?sort=pr%E9nom
 * getQueryParamString( $request , 'sort' ) ; // Error400 : The sort parameter must be written in UTF-8.
 * ```
 *
 * @see getQueryParam() To read a parameter that may hold several values.
 *
 * @package oihana\controllers\helpers
 * @author  Marc Alcaraz (ekameleon)
 * @since   1.4.0
 */
function getQueryParamString( ?Request $request , string $name ) :?string
{
    $value = getQueryParam( $request , $name ) ;

    if( is_array( $value ) )
    {
        throw new Error400( sprintf( 'The %1$s parameter takes a single value : write ?%1$s=…, without brackets.' , $name ) ) ;
    }

    if( !is_scalar( $value ) )
    {
        return null ;
    }

    $text = (string) $value ;

    if( !mb_check_encoding( $text , Charset::UTF_8 ) )
    {
        throw new Error400( sprintf( 'The %s parameter must be written in UTF-8.' , $name ) ) ;
    }

    return $text ;
}
