<?php

namespace tests\oihana\controllers\traits\prepare ;

use Closure ;

use oihana\controllers\enums\ControllerParam ;
use oihana\controllers\traits\prepare\PrepareFacets ;
use oihana\controllers\traits\prepare\PrepareFilter ;
use oihana\controllers\traits\prepare\PrepareLang ;
use oihana\controllers\traits\prepare\PrepareSearch ;
use oihana\controllers\traits\prepare\PrepareSkin ;
use oihana\controllers\traits\prepare\PrepareSort ;
use oihana\exceptions\http\Error400 ;

use PHPUnit\Framework\Attributes\DataProvider ;

/**
 * `?sort[]=name` : a parameter that takes a single value refuses several ones.
 *
 * 🚨 `sort`, `search`, `skin` and `lang` broke on a `TypeError`, a `500` ; `filter` and `facets` were ignored, so the
 * whole list came back as if it were the filtered one.
 */
final class PrepareSeveralValuesTest extends PrepareTestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function parameters() :array
    {
        return
        [
            'facets'                      => [ ControllerParam::FACETS , 'prepareFacets' ] ,
            'filter'                      => [ ControllerParam::FILTER , 'prepareFilter' ] ,
            'lang'                        => [ ControllerParam::LANG   , 'prepareLang'   ] ,
            'search'                      => [ ControllerParam::SEARCH , 'prepareSearch' ] ,
            'skin'                        => [ ControllerParam::SKIN   , 'prepareSkin'   ] ,
            'sort'                        => [ ControllerParam::SORT   , 'prepareSort'   ] ,
            'a parameter read as a facet' => [ 'id'                    , 'prepareFacets' ] ,
        ] ;
    }

    #[DataProvider( 'parameters' )]
    public function testSeveralValuesAreRefused( string $name , string $method ) :void
    {
        $this->expectException( Error400::class ) ;
        $this->expectExceptionMessage( 'The ' . $name . ' parameter takes a single value' ) ;

        $this->prepare( $method , [ $name => [ 'x' ] ] ) ;
    }

    /**
     * Runs a preparer on a request holding these parameters.
     *
     * @param array<string, mixed> $query
     */
    private function prepare( string $method , array $query ) :mixed
    {
        $host = new class
        {
            use PrepareFacets , PrepareFilter , PrepareLang , PrepareSearch , PrepareSkin , PrepareSort ;
        } ;

        $host->params = [ 'id' => ControllerParam::FACETS ] ;

        return Closure::bind( fn( $request ) :mixed => $this->{ $method }( $request ) , $host , $host::class )( $this->request( $query ) ) ;
    }
}
