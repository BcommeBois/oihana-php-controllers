<?php

namespace oihana\controllers\helpers ;

use oihana\exceptions\http\Error400 ;

use Psr\Http\Message\ServerRequestInterface as Request ;

/**
 * Retrieves a single text from the HTTP request query string, and refuses several values.
 *
 * A query string can turn any parameter into a list : `?sort[]=name` arrives as an array. A parameter that expects
 * one text cannot read it, and ignoring it would answer another request than the one that was sent.
 *
 * @param Request|null $request The PSR-7 server request instance. If `null`, no extraction is performed.
 * @param string       $name    The query parameter name or nested key path (e.g. `'page.number'`).
 *
 * @return string|null The text, or `null` when the parameter is absent.
 *
 * @throws Error400 If the parameter holds several values.
 *
 * @example
 * ```php
 * // ?sort=-name
 * getQueryParamString( $request , 'sort' ) ; // '-name'
 *
 * // ?sort[]=name
 * getQueryParamString( $request , 'sort' ) ; // Error400 : The sort parameter takes a single value : write ?sort=…, without brackets.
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

    return is_scalar( $value ) ? (string) $value : null ;
}
