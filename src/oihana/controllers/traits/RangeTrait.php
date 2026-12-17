<?php

namespace oihana\controllers\traits;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

use Slim\Psr7\Factory\StreamFactory;

use oihana\controllers\enums\FileResponseOption;
use oihana\enums\http\HttpHeader;
use oihana\enums\http\HttpStatusCode;
use oihana\files\exceptions\FileException;

use function oihana\controllers\helpers\applyContentHeaders;
use function oihana\controllers\helpers\parseRangeHeader;
use function oihana\files\assertFile;

/**
 * Serves a file as a PSR-7 response with HTTP byte-range support (seekable downloads,
 * media streaming).
 *
 * - No `Range` header → the full file is streamed (`200`) with `Accept-Ranges: bytes`.
 * - A satisfiable single range → only that slice is returned (`206 Partial Content`)
 *   with a `Content-Range` header.
 * - An unsatisfiable range → `416 Range Not Satisfiable`.
 *
 * Multi-range requests fall back to the full content. Neither the file nor a slice is
 * ever loaded in memory : the full file is streamed lazily, a slice is copied into a
 * `php://temp` stream, which keeps 2 MiB in memory and writes the rest on the disk — a
 * player asking `bytes=0-` of a large video costs no more memory than a small range.
 *
 * The `Content-Type` is the one given in {@see FileResponseOption::CONTENT_TYPE}, for the
 * `200` and the `206` alike ; without it, the type is detected from the content. A file
 * whose type is known — recorded when it came in — should always give it : the detection
 * reads the file, several MiB of a large one.
 *
 * @package oihana\controllers\traits
 * @author  Marc Alcaraz (ekameleon)
 * @since   1.0.0
 */
trait RangeTrait
{
    use StatusTrait ;

    /**
     * Serves a file honoring the request `Range` header.
     *
     * A file that does not exist or cannot be read throws : no response is written, and the
     * error handler — which logs the path and never shows it — answers the client.
     *
     * @param ?Request $request  Optional PSR-7 Request object (read for the `Range` header).
     * @param Response $response The PSR-7 Response object to write into.
     * @param string   $file     Absolute path of the file to serve.
     * @param array<string, mixed> $options Optional header switches (see {@see FileResponseOption}) :
     *                           `contentType` for both the `200` and the `206` ; the other
     *                           switches for the `200`, and `Content-Disposition` for the
     *                           `206` only when `useContentDisposition` is `true`.
     *
     * @return Response A `200`, `206` or `416` response.
     *
     * @throws FileException When the file does not exist or cannot be read.
     *
     * @example
     * ```php
     * class VideoController extends Controller
     * {
     *     use RangeTrait ;
     *
     *     public function stream( Request $request , Response $response ) : Response
     *     {
     *         // GET with "Range: bytes=0-1023" -> 206 Partial Content (first 1 KiB)
     *         // GET without a Range header     -> 200 with Accept-Ranges: bytes (full file)
     *         return $this->rangeFileResponse( $request , $response , '/var/media/clip.mp4' ,
     *         [
     *             FileResponseOption::CONTENT_TYPE => 'video/mp4' ,
     *         ]) ;
     *     }
     * }
     * ```
     */
    public function rangeFileResponse( ?Request $request , Response $response , string $file , array $options = [] ) : Response
    {
        assertFile( $file ) ;

        $size = filesize( $file ) ;

        if ( $size === false )
        {
            throw new FileException( sprintf( 'The size of the file "%s" cannot be read.' , $file ) ) ;
        }

        $contentType = $options[ FileResponseOption::CONTENT_TYPE ] ?? null ;
        $contentType = is_string( $contentType ) && $contentType !== '' ? $contentType : null ;

        $response = $response->withHeader( HttpHeader::ACCEPT_RANGES , 'bytes' ) ;

        $range = $request !== null ? parseRangeHeader( $request->getHeaderLine( HttpHeader::RANGE ) , $size ) : null ;

        if ( $range === false )
        {
            return $response
                ->withHeader( HttpHeader::CONTENT_RANGE , 'bytes */' . $size )
                ->withStatus( HttpStatusCode::RANGE_NOT_SATISFIABLE ) ;
        }

        if ( $range === null )
        {
            $response = applyContentHeaders( $response , $file , $contentType , $options , defaultOn : true ) ;
            return $response->withBody( new StreamFactory()->createStreamFromFile( $file ) ) ;
        }

        [ $start , $end ] = $range ;

        $length = $end - $start + 1 ;

        $response = $response
            ->withHeader( HttpHeader::CONTENT_TYPE   , $contentType ?? (string) mime_content_type( $file ) )
            ->withHeader( HttpHeader::CONTENT_LENGTH , (string) $length )
            ->withHeader( HttpHeader::CONTENT_RANGE  , sprintf( 'bytes %d-%d/%d' , $start , $end , $size ) )
            ->withStatus( HttpStatusCode::PARTIAL_CONTENT ) ;

        if ( ( $options[ FileResponseOption::USE_CONTENT_DISPOSITION ] ?? false ) === true )
        {
            $response = applyContentHeaders( $response , $file , null ,
            [
                ...$options ,
                FileResponseOption::USE_CONTENT_TYPE   => false ,
                FileResponseOption::USE_CONTENT_LENGTH => false ,
            ]) ;
        }

        return $response->withBody( new StreamFactory()->createStreamFromResource( $this->rangeSlice( $file , $start , $length ) ) ) ;
    }

    /**
     * Copies a slice of a file into a `php://temp` stream, rewound : 2 MiB at most stay in
     * memory, the rest goes to a temporary file.
     *
     * @param string $file   The path of the file.
     * @param int    $start  The first byte of the slice.
     * @param int    $length The number of bytes of the slice.
     *
     * @return resource The stream of the slice.
     *
     * @throws FileException When the file cannot be opened or copied.
     */
    private function rangeSlice( string $file , int $start , int $length ) :mixed
    {
        $source = fopen( $file , 'rb' ) ;

        if ( $source === false )
        {
            throw new FileException( sprintf( 'The file "%s" cannot be opened.' , $file ) ) ;
        }

        try
        {
            $slice = fopen( 'php://temp' , 'w+b' ) ;

            if ( $slice === false || stream_copy_to_stream( $source , $slice , $length , $start ) !== $length )
            {
                throw new FileException( sprintf( 'A slice of the file "%s" cannot be copied.' , $file ) ) ;
            }

            rewind( $slice ) ;

            return $slice ;
        }
        finally
        {
            fclose( $source ) ;
        }
    }
}
