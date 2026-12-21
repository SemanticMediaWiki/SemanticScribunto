<?php

namespace SMW\Scribunto;

use MediaWiki\Parser\Parser;
use SMW\ParameterProcessorFactory;
use SMW\ParserFunctions\SetParserFunction;
use SMW\ParserFunctions\SubobjectParserFunction;
use SMW\ParserParameterProcessor;
use SMW\Query\Query;
use SMW\Query\QueryContext;
use SMW\Query\QueryProcessor;
use SMW\Query\QueryResult;
use SMW\Services\ServicesFactory as ApplicationFactory;
use SMW\Store;

/**
 * @license GPL-2.0-or-later
 * @since 1.0
 *
 * @author mwjames
 */
class LibraryFactory {

	/**
	 * @var Store
	 */
	private $store;

	/**
	 * @since 1.0
	 *
	 * @param Store $store
	 */
	public function __construct( Store $store ) {
		$this->store = $store;
	}

	/**
	 * Creates a new QueryResult from passed arguments,
	 * utilizing the {@see QueryProcessor}.
	 *
	 * Note: SMW's Store::getQueryResult() returns a debug-output string rather
	 * than a QueryResult when the query uses `format=debug` (and a handful of
	 * other introspection formats). Callers must therefore handle either a
	 * QueryResult or a string — see ScribuntoLuaLibrary::isAQueryResult().
	 *
	 * @since 1.0
	 */
	public function newQueryResultFrom( array $rawParameters ): QueryResult|string {
		[ $queryString, $parameters, $printouts ] = QueryProcessor::getComponentsFromFunctionParams(
			$rawParameters,
			false
		);

		QueryProcessor::addThisPrintout( $printouts, $parameters );

		$processedParameters = QueryProcessor::getProcessedParams( $parameters, $printouts );

		$query = QueryProcessor::createQuery(
			$queryString,
			$processedParameters,
			QueryContext::INLINE_QUERY,
			'',
			$printouts
		);

		if ( defined( Query::class . '::PROC_CONTEXT' ) ) {
			$query->setOption( Query::PROC_CONTEXT, 'SSC.LibraryFactory' );
		}

		$query->setOption( LuaAskResultProcessor::LINK_OPTION, $processedParameters['link']->getValue() );

		return $this->store->getQueryResult( $query );
	}

	/**
	 * @since 1.0
	 *
	 * @param QueryResult|string $queryResult
	 *
	 * @return LuaAskResultProcessor
	 */
	public function newLuaAskResultProcessor( QueryResult $queryResult ): LuaAskResultProcessor {
		return new LuaAskResultProcessor( $queryResult );
	}

	/**
	 * Creates a new ParserParameterProcessor from passed arguments
	 *
	 * @since 1.0
	 *
	 * @param array $arguments
	 *
	 * @return ParserParameterProcessor
	 */
	public function newParserParameterProcessorFrom( $arguments ): ParserParameterProcessor {
		return ParameterProcessorFactory::newFromArray( $arguments );
	}

	/**
	 * Creates a new SetParserFunction utilizing a Parser
	 *
	 * @since 1.0
	 *
	 * @param Parser $parser
	 *
	 * @return SetParserFunction
	 */
	public function newSetParserFunction( Parser $parser ): SetParserFunction {
		return ApplicationFactory::getInstance()->newParserFunctionFactory()->newSetParserFunction( $parser );
	}

	/**
	 * Creates a new SubobjectParserFunction utilizing a Parser
	 *
	 * @since 1.0
	 *
	 * @param Parser $parser
	 *
	 * @return SubobjectParserFunction
	 */
	public function newSubobjectParserFunction( Parser $parser ): SubobjectParserFunction {
		return ApplicationFactory::getInstance()->newParserFunctionFactory()->newSubobjectParserFunction( $parser );
	}
}
