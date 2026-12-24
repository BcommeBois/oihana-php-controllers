<?php

namespace tests\oihana\controllers\traits\prepare;

use xyz\oihana\schema\Pagination;

use oihana\controllers\traits\prepare\PrepareLimit;

use PHPUnit\Framework\Attributes\DataProvider;

final class PrepareLimitTest extends PrepareTestCase
{
    private function host(): object
    {
        // LimitTrait already declares ?int $limit / ?int $offset; set them on the instance.
        $host = new class { use PrepareLimit; } ;
        $host->limit  = 20 ;
        $host->offset = 0 ;
        return $host ;
    }

    private function prepareLimit( object $host , $request , array $args , array &$params , int $default = 0 ): int
    {
        $ref = new \ReflectionMethod( $host , 'prepareLimit' ) ;
        $a   = [ $request , $args , &$params , $default ] ;
        return $ref->invokeArgs( $host , $a ) ;
    }

    private function prepareOffset( object $host , string $offset , array &$params ): int
    {
        $ref = new \ReflectionMethod( $host , 'prepareOffset' ) ;
        $a   = [ $this->request( [ Pagination::OFFSET => $offset ] ) , [] , &$params , 0 ] ;
        return $ref->invokeArgs( $host , $a ) ;
    }

    /**
     * @return array<string,array{string}>
     */
    public static function unreadableOffsets(): array
    {
        return
        [
            'a negative number'    => [ '-1'                   ] ,
            'a text'               => [ 'abc'                  ] ,
            'more than an integer' => [ '99999999999999999999' ] ,
        ] ;
    }

    public function testQueryLimitIsClampedAndRegistered(): void
    {
        $host = $this->host() ;
        $host->minLimit = 0 ;
        $host->maxLimit = 100 ;

        $params = [] ;
        $this->assertSame( 50 , $this->prepareLimit( $host , $this->request( [ Pagination::LIMIT => '50' ] ) , [] , $params ) ) ;
        $this->assertSame( 50 , $params[ Pagination::LIMIT ] ) ;
    }

    public function testQueryLimitAboveMaxIsRejectedAndFallsBackToProperty(): void
    {
        $host = $this->host() ;
        $host->minLimit = 0 ;
        $host->maxLimit = 100 ;

        $params = [] ;
        // 999 is out of [0,100] -> filter_var returns false -> not int -> property value.
        $this->assertSame( 20 , $this->prepareLimit( $host , $this->request( [ Pagination::LIMIT => '999' ] ) , [] , $params ) ) ;
    }

    public function testWithoutRequestUsesPropertyValue(): void
    {
        $params = [] ;
        $this->assertSame( 20 , $this->prepareLimit( $this->host() , null , [] , $params ) ) ;
    }

    public function testPrepareOffsetReadsAndRegistersTheQueryOffset(): void
    {
        $params = [] ;

        $this->assertSame( 15 , $this->prepareOffset( $this->host() , '15' , $params ) ) ;
        $this->assertSame( 15 , $params[ Pagination::OFFSET ] ) ;
    }

    /**
     * With pages of 100 items at most, the sixth page of 25 items starts at 125.
     */
    public function testPrepareOffsetIgnoresTheMaximumOfTheLimit(): void
    {
        $host = $this->host() ;
        $host->minLimit = 0 ;
        $host->maxLimit = 100 ;

        $params = [] ;

        $this->assertSame( 125 , $this->prepareOffset( $host , '125' , $params ) ) ;
        $this->assertSame( 125 , $params[ Pagination::OFFSET ] ) ;
    }

    public function testPrepareOffsetIgnoresTheMinimumOfTheLimit(): void
    {
        $host = $this->host() ;
        $host->minLimit = 10 ;
        $host->offset   = 50 ;

        $params = [] ;

        $this->assertSame( 0 , $this->prepareOffset( $host , '0' , $params ) ) ;
        $this->assertSame( 5 , $this->prepareOffset( $host , '5' , $params ) ) ;
    }

    public function testPrepareOffsetIgnoresTheBoundsOfThePagination(): void
    {
        $host = $this->host() ;
        $host->pagination = new Pagination( [ Pagination::MIN_LIMIT => 10 , Pagination::MAX_LIMIT => 100 ] ) ;

        $params = [] ;

        $this->assertSame( 5   , $this->prepareOffset( $host , '5'   , $params ) ) ;
        $this->assertSame( 125 , $this->prepareOffset( $host , '125' , $params ) ) ;
    }

    public function testPrepareOffsetHasNoMaximumWithoutBounds(): void
    {
        $params = [] ;

        $this->assertSame( 101         , $this->prepareOffset( $this->host() , '101' , $params ) ) ;
        $this->assertSame( PHP_INT_MAX , $this->prepareOffset( $this->host() , (string) PHP_INT_MAX , $params ) ) ;
    }

    #[DataProvider( 'unreadableOffsets' )]
    public function testPrepareOffsetFallsBackToThePropertyOnAnUnreadableOffset( string $offset ): void
    {
        $host = $this->host() ;
        $host->offset = 7 ;

        $params = [] ;

        $this->assertSame( 7 , $this->prepareOffset( $host , $offset , $params ) ) ;
    }
}
