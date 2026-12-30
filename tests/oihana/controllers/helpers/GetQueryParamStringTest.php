<?php

namespace tests\oihana\controllers\helpers ;

use oihana\exceptions\http\Error400 ;

use PHPUnit\Framework\Attributes\DataProvider ;
use PHPUnit\Framework\TestCase ;

use Psr\Http\Message\ServerRequestInterface as Request ;

use function oihana\controllers\helpers\getQueryParamString ;

/**
 * A query parameter that expects one text refuses several values, and a text that is not written in UTF-8, instead of failing
 * later or being ignored.
 */
final class GetQueryParamStringTest extends TestCase
{
    /**
     * @return array<string, array{array<string, mixed>, string|null}>
     */
    public static function values() :array
    {
        return
        [
            'a text'       => [ [ 'sort' => '-name' ] , '-name' ] ,
            'an empty one' => [ [ 'sort' => ''      ] , ''      ] ,
            'a number'     => [ [ 'sort' => 12      ] , '12'    ] ,
            'accents'      => [ [ 'sort' => 'chêne' ] , 'chêne' ] ,
            'null'         => [ [ 'sort' => null    ] , null    ] ,
            'absent'       => [ [ 'page' => '1'     ] , null    ] ,
        ] ;
    }

    /**
     * @param array<string, mixed> $query
     */
    #[DataProvider( 'values' )]
    public function testReadsOneValue( array $query , ?string $expected ) :void
    {
        $this->assertSame( $expected , getQueryParamString( $this->request( $query ) , 'sort' ) ) ;
    }

    public function testNoRequestMeansNoValue() :void
    {
        $this->assertNull( getQueryParamString( null , 'sort' ) ) ;
    }

    public function testReadsANestedKey() :void
    {
        $this->assertSame( '2' , getQueryParamString( $this->request( [ 'page' => [ 'number' => '2' ] ] ) , 'page.number' ) ) ;
    }

    /**
     * `?sort[]=name`, `?sort[by]=name` and `?sort[]=`.
     *
     * @return array<string, array{array<array-key, string>}>
     */
    public static function lists() :array
    {
        return
        [
            'a list'   => [ [ 'name' ] ] ,
            'a map'    => [ [ 'by' => 'name' ] ] ,
            'an empty' => [ [ '' ] ] ,
        ] ;
    }

    /**
     * @param array<array-key, string> $value
     */
    #[DataProvider( 'lists' )]
    public function testSeveralValuesAreRefused( array $value ) :void
    {
        $this->expectException( Error400::class ) ;
        $this->expectExceptionCode( 400 ) ;
        $this->expectExceptionMessage( 'The sort parameter takes a single value : write ?sort=…, without brackets.' ) ;

        getQueryParamString( $this->request( [ 'sort' => $value ] ) , 'sort' ) ;
    }

    /**
     * `ch%EAne` (ISO-8859-1), a character cut in the middle, and a byte that no UTF-8 text holds.
     *
     * @return array<string, array{string}>
     */
    public static function unreadable() :array
    {
        return
        [
            'another encoding' => [ "ch\xEAne"   ] ,
            'a cut character'  => [ "ch\xC3"     ] ,
            'a lost byte'      => [ "oak \xFF"   ] ,
        ] ;
    }

    /**
     * @param string $value
     */
    #[DataProvider( 'unreadable' )]
    public function testATextThatIsNotInUtf8IsRefused( string $value ) :void
    {
        $this->expectException( Error400::class ) ;
        $this->expectExceptionCode( 400 ) ;
        $this->expectExceptionMessage( 'The sort parameter must be written in UTF-8.' ) ;

        getQueryParamString( $this->request( [ 'sort' => $value ] ) , 'sort' ) ;
    }

    /**
     * @param array<string, mixed> $query
     */
    private function request( array $query ) :Request
    {
        $request = static::createStub( Request::class ) ;
        $request->method( 'getQueryParams' )->willReturn( $query ) ;
        return $request ;
    }
}
