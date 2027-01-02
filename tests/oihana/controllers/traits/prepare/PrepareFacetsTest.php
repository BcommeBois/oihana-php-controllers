<?php

namespace tests\oihana\controllers\traits\prepare;

use oihana\controllers\enums\ControllerParam;
use oihana\controllers\traits\BaseUrlTrait;
use oihana\controllers\traits\prepare\PrepareFacets;
use oihana\exceptions\http\Error400;
use oihana\logging\LoggerTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;
use Slim\Psr7\Factory\ServerRequestFactory;

final class PrepareFacetsTest extends PrepareTestCase
{
    private function host(): object
    {
        $logger = $this->createMock( LoggerInterface::class ) ;
        $logger->expects( $this->never() )->method( $this->anything() ) ;

        $host = new class { use PrepareFacets, LoggerTrait; } ;
        $host->setLogger( $logger ) ;
        return $host ;
    }

    private function hostWithIdFacet(): object
    {
        $host = $this->host() ;
        $host->params = [ 'id' => ControllerParam::FACETS ] ; // ParamsTrait property
        return $host ;
    }

    private function prepare( object $host , $request , array $args , array &$params ): ?array
    {
        $ref = new \ReflectionMethod( $host , 'prepareFacets' ) ;
        $a   = [ $request , $args , &$params ] ;
        return $ref->invokeArgs( $host , $a ) ;
    }

    private function assertRefused( object $host , array $query , string $message ): void
    {
        $params = [] ;
        try
        {
            $this->prepare( $host , $this->request( $query ) , [ ControllerParam::FACETS => [ 'seed' => 1 ] ] , $params ) ;
            $this->fail( 'An unreadable facets parameter must be refused.' ) ;
        }
        catch ( Error400 $e )
        {
            $this->assertSame( 400 , $e->getCode() ) ;
            $this->assertSame( $message , $e->getMessage() ) ;
        }
        $this->assertSame( [] , $params ) ;
    }

    // ----------- ?facets=

    public function testValidJsonFacetsAreMergedAndRegistered(): void
    {
        $params = [] ;
        $result = $this->prepare( $this->host() , $this->request( [ ControllerParam::FACETS => '{"price":"asc"}' ] ) , [ ControllerParam::FACETS => [ 'seed' => 1 ] ] , $params ) ;

        $this->assertSame( [ 'seed' => 1 , 'price' => 'asc' ] , $result ) ;
        $this->assertSame( '{"price":"asc"}' , $params[ ControllerParam::FACETS ] ) ;
    }

    public function testInvalidJsonFacetsAreRefusedWithError400(): void
    {
        $this->assertRefused( $this->host() , [ ControllerParam::FACETS => '{"price":"asc"' ] , 'The facets parameter is not valid JSON.' ) ;
    }

    public static function notArrays(): array
    {
        return
        [
            'int'    => [ '42'   , 'int'    ] ,
            'float'  => [ '1.5'  , 'float'  ] ,
            'string' => [ '"x"'  , 'string' ] ,
            'bool'   => [ 'true' , 'bool'   ] ,
        ];
    }

    #[DataProvider('notArrays')]
    public function testValidJsonButNotArrayFacetsAreRefusedWithError400( string $facets , string $type ): void
    {
        $this->assertRefused( $this->host() , [ ControllerParam::FACETS => $facets ] , 'The facets parameter must be a JSON object or list, ' . $type . ' given.' ) ;
    }

    public function testAbsentFacetsReturnArgsFacets(): void
    {
        $params = [] ;
        $this->assertSame( [ 'seed' => 1 ] , $this->prepare( $this->host() , $this->request() , [ ControllerParam::FACETS => [ 'seed' => 1 ] ] , $params ) ) ;
        $this->assertSame( [] , $params ) ;
    }

    public function testEmptyFacetsMeanNoFacets(): void
    {
        $params = [] ;
        $this->assertSame( [ 'seed' => 1 ] , $this->prepare( $this->host() , $this->request( [ ControllerParam::FACETS => '' ] ) , [ ControllerParam::FACETS => [ 'seed' => 1 ] ] , $params ) ) ;
        $this->assertSame( [] , $params ) ;
    }

    public function testNullFacetsMeanNoFacets(): void
    {
        $params = [] ;
        $this->assertSame( [ 'seed' => 1 ] , $this->prepare( $this->host() , $this->request( [ ControllerParam::FACETS => 'null' ] ) , [ ControllerParam::FACETS => [ 'seed' => 1 ] ] , $params ) ) ;
        $this->assertSame( [] , $params ) ;
    }

    public function testNoRequestReturnsArgsFacets(): void
    {
        $params = [] ;
        $this->assertSame( [ 'a' => 1 ] , $this->prepare( $this->host() , null , [ ControllerParam::FACETS => [ 'a' => 1 ] ] , $params ) ) ;
    }

    // ----------- the address of the answer

    public static function addresses(): array
    {
        return
        [
            'facets'                  => [ [ ControllerParam::FACETS => '{"city":"Lyon"}' ] , '/users?facets=%7B%22city%22%3A%22Lyon%22%7D' ] ,
            'special characters'      => [ [ ControllerParam::FACETS => '{"city":"Saint-Étienne & 100%+"}' ] , '/users?facets=%7B%22city%22%3A%22Saint-%C3%89tienne%20%26%20100%25%2B%22%7D' ] ,
            'a parameter and a facet' => [ [ 'id' => '[1,2]' , ControllerParam::FACETS => '{"city":"Lyon"}' ] , '/users?id=%5B1%2C2%5D&facets=%7B%22city%22%3A%22Lyon%22%7D' ] ,
        ];
    }

    #[DataProvider('addresses')]
    public function testTheAddressOfTheAnswerGivesTheSameFacets( array $query , string $expected ): void
    {
        $host = new class { use BaseUrlTrait , PrepareFacets ; } ;
        $host->params = [ 'id' => ControllerParam::FACETS ] ;

        $params  = [] ;
        $facets  = $this->prepare( $host , $this->request( $query ) , [] , $params ) ;
        $request = new ServerRequestFactory()->createServerRequest( 'GET' , '/users' ) ;
        $address = $host->getCurrentPath( $request , $params ) ;

        $this->assertSame( $expected , $address ) ;

        parse_str( (string) parse_url( $address , PHP_URL_QUERY ) , $again ) ;

        $this->assertSame( $query , $again ) ;
        $this->assertSame( $facets , $this->prepare( $host , $this->request( $again ) , [] , $params ) ) ;
    }

    // ----------- a parameter declared as a facet (?id=)

    public function testParamsFacetsInjectionFromDefinition(): void
    {
        $params = [] ;
        $result = $this->prepare( $this->hostWithIdFacet() , $this->request( [ 'id' => '[1,2]' , ControllerParam::FACETS => '{}' ] ) , [] , $params ) ;

        $this->assertArrayHasKey( 'id' , $result ) ;
        $this->assertSame( [ 1 , 2 ] , $result['id'] ) ;
        $this->assertSame( '[1,2]' , $params[ 'id' ] ) ;
    }

    public function testParamsFacetsAcceptAJsonScalar(): void
    {
        $params = [] ;
        $result = $this->prepare( $this->hostWithIdFacet() , $this->request( [ 'id' => '12' ] ) , [] , $params ) ;

        $this->assertSame( [ 'id' => 12 ] , $result ) ;
        $this->assertSame( '12' , $params[ 'id' ] ) ;
    }

    public static function unreadableIds(): array
    {
        return
        [
            'unquoted identifier' => [ 'abc'     ] ,
            'unclosed list'       => [ '[12,255' ] ,
        ];
    }

    #[DataProvider('unreadableIds')]
    public function testParamsFacetsThatAreNotJsonAreRefusedWithError400( string $id ): void
    {
        $this->assertRefused( $this->hostWithIdFacet() , [ 'id' => $id ] , 'The id parameter is not valid JSON.' ) ;
    }

    public function testEmptyParamsFacetMeansNoFacet(): void
    {
        $params = [] ;
        $result = $this->prepare( $this->hostWithIdFacet() , $this->request( [ 'id' => '' ] ) , [ ControllerParam::FACETS => [ 'seed' => 1 ] ] , $params ) ;

        $this->assertSame( [ 'seed' => 1 ] , $result ) ;
        $this->assertSame( [] , $params ) ;
    }

    public function testAbsentParamsFacetMeansNoFacet(): void
    {
        $params = [] ;
        $result = $this->prepare( $this->hostWithIdFacet() , $this->request() , [ ControllerParam::FACETS => [ 'seed' => 1 ] ] , $params ) ;

        $this->assertSame( [ 'seed' => 1 ] , $result ) ;
        $this->assertSame( [] , $params ) ;
    }
}
