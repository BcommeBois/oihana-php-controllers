<?php

namespace tests\oihana\controllers\traits;

use oihana\controllers\enums\FileResponseOption;
use oihana\enums\http\HttpHeader;
use oihana\enums\http\HttpStatusCode;
use oihana\files\exceptions\FileException;

use PHPUnit\Framework\TestCase;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface as Request;

use Slim\Psr7\Factory\ResponseFactory;

final class RangeTraitTest extends TestCase
{
    private RangeServer $mock;

    private string $dir;
    private string $file;

    protected function setUp(): void
    {
        $this->mock = new RangeServer();

        $this->dir  = sys_get_temp_dir() . '/range_trait_' . uniqid();
        mkdir( $this->dir );
        $this->file = $this->dir . '/hello.txt';
        file_put_contents( $this->file , 'hello world' ); // 11 bytes
    }

    protected function tearDown(): void
    {
        @unlink( $this->file );
        @rmdir( $this->dir );
    }

    private function response(): ResponseInterface
    {
        return new ResponseFactory()->createResponse() ;
    }

    private function request( string $range ): Request
    {
        $request = $this->createStub( Request::class ) ;
        $request->method('getHeaderLine')->willReturn( $range ) ;
        return $request ;
    }

    public function testFullContentWhenNoRange(): void
    {
        $result = $this->mock->rangeFileResponse( null , $this->response() , $this->file ) ;

        $this->assertSame( 200 , $result->getStatusCode() );
        $this->assertSame( 'bytes' , $result->getHeaderLine( HttpHeader::ACCEPT_RANGES ) );
        $this->assertSame( 'hello world' , (string) $result->getBody() );
    }

    public function testPartialContentClosedRange(): void
    {
        $result = $this->mock->rangeFileResponse( $this->request( 'bytes=0-4' ) , $this->response() , $this->file ) ;

        $this->assertSame( HttpStatusCode::PARTIAL_CONTENT , $result->getStatusCode() );
        $this->assertSame( 'bytes 0-4/11' , $result->getHeaderLine( HttpHeader::CONTENT_RANGE ) );
        $this->assertSame( '5' , $result->getHeaderLine( HttpHeader::CONTENT_LENGTH ) );
        $this->assertSame( 'hello' , (string) $result->getBody() );
    }

    public function testPartialContentOpenEnded(): void
    {
        $result = $this->mock->rangeFileResponse( $this->request( 'bytes=6-' ) , $this->response() , $this->file ) ;

        $this->assertSame( 'bytes 6-10/11' , $result->getHeaderLine( HttpHeader::CONTENT_RANGE ) );
        $this->assertSame( 'world' , (string) $result->getBody() );
    }

    public function testPartialContentSuffix(): void
    {
        $result = $this->mock->rangeFileResponse( $this->request( 'bytes=-5' ) , $this->response() , $this->file ) ;

        $this->assertSame( 'bytes 6-10/11' , $result->getHeaderLine( HttpHeader::CONTENT_RANGE ) );
        $this->assertSame( 'world' , (string) $result->getBody() );
    }

    public function testUnsatisfiableRangeReturns416(): void
    {
        $result = $this->mock->rangeFileResponse( $this->request( 'bytes=99999-' ) , $this->response() , $this->file ) ;

        $this->assertSame( HttpStatusCode::RANGE_NOT_SATISFIABLE , $result->getStatusCode() );
        $this->assertSame( 'bytes */11' , $result->getHeaderLine( HttpHeader::CONTENT_RANGE ) );
    }

    public function testMultiRangeFallsBackToFullContent(): void
    {
        $result = $this->mock->rangeFileResponse( $this->request( 'bytes=0-2,5-7' ) , $this->response() , $this->file ) ;

        $this->assertSame( 200 , $result->getStatusCode() );
        $this->assertSame( 'hello world' , (string) $result->getBody() );
    }

    public function testAMissingFileThrowsWithoutWritingAResponse(): void
    {
        $this->expectException( FileException::class );

        $this->mock->rangeFileResponse( null , $this->response() , $this->dir . '/nope.txt' ) ;
    }

    public function testTheGivenTypeIsSentForTheFullContent(): void
    {
        $result = $this->mock->rangeFileResponse( null , $this->response() , $this->file , [ FileResponseOption::CONTENT_TYPE => 'application/x-sample' ] ) ;

        $this->assertSame( 'application/x-sample' , $result->getHeaderLine( HttpHeader::CONTENT_TYPE ) );
    }

    public function testTheGivenTypeIsSentForASlice(): void
    {
        $result = $this->mock->rangeFileResponse( $this->request( 'bytes=0-4' ) , $this->response() , $this->file , [ FileResponseOption::CONTENT_TYPE => 'application/x-sample' ] ) ;

        $this->assertSame( 'application/x-sample' , $result->getHeaderLine( HttpHeader::CONTENT_TYPE ) );
    }

    public function testWithoutAGivenTypeTheTypeIsDetected(): void
    {
        $result = $this->mock->rangeFileResponse( $this->request( 'bytes=0-4' ) , $this->response() , $this->file ) ;

        $this->assertSame( 'text/plain' , $result->getHeaderLine( HttpHeader::CONTENT_TYPE ) );
    }

    public function testASliceCarriesTheDispositionOnlyWhenAsked(): void
    {
        $plain = $this->mock->rangeFileResponse( $this->request( 'bytes=0-4' ) , $this->response() , $this->file ) ;

        $this->assertFalse( $plain->hasHeader( HttpHeader::CONTENT_DISPOSITION ) );

        $inline = $this->mock->rangeFileResponse( $this->request( 'bytes=0-4' ) , $this->response() , $this->file ,
        [
            FileResponseOption::USE_CONTENT_DISPOSITION => true ,
            FileResponseOption::CONTENT_DISPOSITION     => 'inline; filename="hello.txt"' ,
        ]) ;

        $this->assertSame( 'inline; filename="hello.txt"' , $inline->getHeaderLine( HttpHeader::CONTENT_DISPOSITION ) );
        $this->assertSame( '5' , $inline->getHeaderLine( HttpHeader::CONTENT_LENGTH ) , 'the length stays the one of the slice' );
    }

    public function testAnOpenEndedRangeOfALargeFileIsNotLoadedInMemory(): void
    {
        $large = $this->dir . '/large.bin' ;
        $chunk = str_repeat( 'a' , 1048576 ) ;
        $file  = fopen( $large , 'wb' ) ;

        $this->assertIsResource( $file );

        for ( $i = 0 ; $i < 16 ; $i++ )
        {
            fwrite( $file , $chunk ) ;
        }

        fclose( $file ) ;
        unset( $chunk ) ;

        memory_reset_peak_usage() ;
        $before = memory_get_usage() ;

        $result = $this->mock->rangeFileResponse( $this->request( 'bytes=1-' ) , $this->response() , $large , [ FileResponseOption::CONTENT_TYPE => 'application/octet-stream' ] ) ;

        $peak = memory_get_peak_usage() - $before ;

        $this->assertSame( HttpStatusCode::PARTIAL_CONTENT , $result->getStatusCode() );
        $this->assertSame( 16777215 , $result->getBody()->getSize() );
        $this->assertSame( 'aaaa' , $result->getBody()->read( 4 ) );
        $this->assertLessThan( 4194304 , $peak , 'a 16 MiB slice keeps less than 4 MiB in memory' );

        unlink( $large ) ;
    }
}
