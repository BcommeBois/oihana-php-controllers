<?php

namespace tests\oihana\controllers\traits\prepare;

use oihana\controllers\enums\ControllerParam;
use oihana\controllers\enums\Skin;
use oihana\controllers\traits\prepare\PrepareSkin;
use oihana\exceptions\http\Error400;

use PHPUnit\Framework\Attributes\DataProvider;

final class PrepareSkinTest extends PrepareTestCase
{
    private function host(): object
    {
        return new class { use PrepareSkin; } ;
    }

    private function prepare( object $host , $request , array $init , array &$params , ?string $method = null ): ?string
    {
        $ref = new \ReflectionMethod( $host , 'prepareSkin' ) ;
        $a   = [ $request , $init , &$params , $method ] ;
        return $ref->invokeArgs( $host , $a ) ;
    }

    private function prepareListed( object $host , $request ): string
    {
        return ( new \ReflectionMethod( $host , 'prepareListedSkin' ) )->invoke( $host , $request , Skin::FULL ) ;
    }

    public function testInitializeSkins(): void
    {
        $host = $this->host() ;
        ( new \ReflectionMethod( $host , 'initializeSkins' ) )->invoke( $host ,
        [
            ControllerParam::SKIN_DEFAULT => 'compact' ,
            ControllerParam::SKIN_METHODS => [ 'edit' => 'editor' ] ,
            ControllerParam::SKINS        => [ 'compact' , 'editor' ] ,
        ]) ;

        $this->assertSame( 'compact' , $host->skinDefault ) ;
        $this->assertSame( [ 'edit' => 'editor' ] , $host->skinMethods ) ;
        $this->assertSame( [ 'compact' , 'editor' ] , $host->skins ) ;
    }

    public function testValidQuerySkinIsRegistered(): void
    {
        $host = $this->host() ;
        $host->skins = [ 'compact' , 'editor' ] ;

        $params = [] ;
        $result = $this->prepare( $host , $this->request( [ ControllerParam::SKIN => 'editor' ] ) , [] , $params ) ;

        $this->assertSame( 'editor' , $result ) ;
        $this->assertSame( 'editor' , $params[ ControllerParam::SKIN ] ) ;
    }

    public function testMethodSpecificSkinOverride(): void
    {
        $host = $this->host() ;
        $host->skins       = [ 'compact' , 'editor' ] ;
        $host->skinMethods = [ 'edit' => 'editor' ] ;

        $params = [] ;
        $result = $this->prepare( $host , null , [] , $params , 'edit' ) ;

        $this->assertSame( 'editor' , $result ) ;
    }

    public function testInvalidSkinReturnsNull(): void
    {
        $host = $this->host() ;
        $host->skins = [ 'compact' ] ;

        $params = [] ;
        $this->assertNull( $this->prepare( $host , $this->request( [ ControllerParam::SKIN => 'unknown' ] ) , [] , $params ) ) ;
    }

    /**
     * The request only chooses in the list : without one, it is not read, and a skin kept for the server is never given.
     */
    #[DataProvider( 'listedSkins' )]
    public function testAListedSkinIsTheOnlyOneARequestGets( ?array $skins , ?string $default , ?string $asked , string $expected ): void
    {
        $host              = $this->host() ;
        $host->skinDefault = $default ;
        $host->skins       = $skins ;

        $request = $this->request( $asked === null ? [] : [ ControllerParam::SKIN => $asked ] ) ;

        $this->assertSame( $expected , $this->prepareListed( $host , $request ) ) ;
    }

    /**
     * @return array<string, array{ ?list<string> , ?string , ?string , string }>
     */
    public static function listedSkins(): array
    {
        $list = [ Skin::COMPACT , Skin::LIST ] ;

        return
        [
            'nothing named'                   => [ null  , null          , null           , Skin::FULL    ] ,
            'no list, the request asks'       => [ null  , null          , Skin::INTERNAL , Skin::FULL    ] ,
            'a default one, no list'          => [ null  , Skin::COMPACT , Skin::INTERNAL , Skin::COMPACT ] ,
            'a list, nothing asked'           => [ $list , Skin::COMPACT , null           , Skin::COMPACT ] ,
            'a list, one of it asked'         => [ $list , Skin::COMPACT , 'LIST'         , Skin::LIST    ] ,
            'a list, another one asked'       => [ $list , Skin::COMPACT , Skin::INTERNAL , Skin::COMPACT ] ,
            'a default one out of the list'   => [ $list , Skin::MAP     , null           , Skin::MAP     ] ,
            'a list without a default one'    => [ $list , null          , null           , Skin::FULL    ] ,
            'an empty list, the request asks' => [ []    , null          , Skin::COMPACT  , Skin::FULL    ] ,
        ] ;
    }

    public function testAListedSkinWithoutRequestIsTheDefaultOne(): void
    {
        $host        = $this->host() ;
        $host->skins = [ Skin::COMPACT ] ;

        $this->assertSame( Skin::FULL , $this->prepareListed( $host , null ) ) ;
    }

    public function testSeveralListedSkinsAreRefused(): void
    {
        $host        = $this->host() ;
        $host->skins = [ Skin::COMPACT ] ;

        $this->expectException( Error400::class ) ;

        $this->prepareListed( $host , $this->request( [ ControllerParam::SKIN => [ Skin::COMPACT ] ] ) ) ;
    }
}
