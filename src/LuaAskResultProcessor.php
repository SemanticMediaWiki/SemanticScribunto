<?php

namespace SMW\Scribunto;

use MediaWiki\Linker\Linker;
use SMW\DataValues\DataValue;
use SMW\DataValues\NumberValue;
use SMW\Query\PrintRequest;
use SMW\Query\QueryResult;
use SMW\Query\Result\ResultArray;

/**
 * Class LuaAskResultProcessor
 *
 * @license GPL-2.0-or-later
 * @since 1.0
 *
 * @author Tobias Oetterer
 *
 * @package SMW\Scribunto
 */
class LuaAskResultProcessor {

	/**
	 * Query option holding the `link` parameter of the ask call: `all`, `subject` or `none`.
	 */
	public const LINK_OPTION = 'ssc.link';

	/**
	 * Cached representations of "true" — shared across all processor instances
	 * within a request because the message bundle is request-stable.
	 */
	private static ?array $msgTrue = null;

	/**
	 * Fallback index for printouts without a label.
	 */
	private int $numericIndex;

	private QueryResult $queryResult;

	private readonly Linker $linker;

	/**
	 * Memoised PrintRequest labels, keyed by spl_object_id.
	 * Per-processor (i.e. per-ask-call) scope.
	 *
	 * @var array<int, int|string>
	 */
	private array $printRequestLabels = [];

	public function __construct( QueryResult $queryResult ) {
		$this->queryResult = $queryResult;
		if ( self::$msgTrue === null ) {
			self::$msgTrue = explode( ',', wfMessage( 'smw_true_words' )->text() . ',true,t,yes,y' );
		}
		$this->numericIndex = 1;
		$this->linker = new Linker();
	}

	/**
	 * Extracts the data in {@see $queryResult} and returns it as a table
	 * usable in lua context
	 *
	 * @uses getDataFromQueryResultRow
	 *
	 * @return array|null
	 */
	public function getProcessedResult() {
		$result = null;

		if ( $this->queryResult->getCount() ) {

			$result = [];

			while ( $resultRow = $this->queryResult->getNext() ) {
				$result[] = $this->getDataFromQueryResultRow( $resultRow );
			}
		}

		return $result;
	}

	/**
	 * Extracts the data of a single result row in the {@see $queryResult}
	 * and returns it as a table usable in lua context
	 *
	 * @param array $resultRow result row as an array of {@see ResultArray} objects
	 *
	 * @uses getDataFromResultArray
	 *
	 * @return array
	 */
	public function getDataFromQueryResultRow( array $resultRow ) {
		$rowData = [];

		/** @var ResultArray $resultArray */
		foreach ( $resultRow as $resultArray ) {

			// get key and data
			[ $key, $data ] = $this->getDataFromResultArray( $resultArray );

			$rowData[$key] = $data;
		}
		return $rowData;
	}

	/**
	 * Extracts the data of a single printRequest / query field
	 *
	 * @param ResultArray $resultArray
	 *
	 * @uses getKeyFromPrintRequest, getValueFromDataValue, extractLuaDataFromDVData
	 *
	 * @return array array ( int|string, array )
	 */
	public function getDataFromResultArray( ResultArray $resultArray ) {
		$printRequest = $resultArray->getPrintRequest();

		// first, extract the key (label), if any
		$key = $this->getKeyFromPrintRequest( $printRequest );

		$linker = $this->getLinkerForPrintRequest( $printRequest );
		$resultArrayData = [];

		// then get all data that is stored in this printRequest / query field
		/** @var DataValue $dataValue */
		while ( ( $dataValue = $resultArray->getNextDataValue() ) !== false ) {

			$resultArrayData[] = $this->getValueFromDataValue( $dataValue, $linker );
		}

		$resultArrayData = $this->extractLuaDataFromDVData( $resultArrayData );

		return [ $key, $resultArrayData ];
	}

	/**
	 * Takes an smw query print request and tries to retrieve the label
	 * falls back to {@see getNumericIndex} if none was found
	 *
	 * @param PrintRequest $printRequest
	 *
	 * @uses getNumericIndex
	 *
	 * @return int|string
	 */
	public function getKeyFromPrintRequest( PrintRequest $printRequest ) {
		$id = spl_object_id( $printRequest );
		if ( isset( $this->printRequestLabels[$id] ) ) {
			return $this->printRequestLabels[$id];
		}
		$label = $printRequest->getLabel() !== ''
			? $printRequest->getText( SMW_OUTPUT_WIKI )
			: $this->getNumericIndex();
		$this->printRequestLabels[$id] = $label;
		return $label;
	}

	private function getLinkerForPrintRequest( PrintRequest $printRequest ): ?Linker {
		return match ( $this->queryResult->getQuery()->getOption( self::LINK_OPTION ) ) {
			'none' => null,
			'subject' => $printRequest->isMode( PrintRequest::PRINT_THIS ) ? $this->linker : null,
			default => $this->linker,
		};
	}

	/**
	 * Extracts the data of a single value of the current printRequest / query field
	 * The value is formatted according to the type of the property
	 *
	 * @param DataValue $dataValue
	 * @param Linker|null $linker null returns the value without links
	 *
	 * @return mixed
	 */
	public function getValueFromDataValue( DataValue $dataValue, ?Linker $linker ) {
		switch ( $dataValue->getTypeID() ) {
			case '_boo':
				// boolean value found, convert it
				$value = in_array( strtolower( $dataValue->getWikiValue() ?? 'null' ), self::$msgTrue );
				break;
			case '_num':
				// number value found
				/** @var NumberValue $dataValue */
				$value = $dataValue->getNumber();
				$value = ( $value == (int)$value ) ? intval( $value ) : $value;
				break;
			default:
				$value = $dataValue->getShortText( SMW_OUTPUT_WIKI, $linker );
		}

		return $value;
	}

	/**
	 * Takes an array of data fields and returns either null, a single value or a lua table.
	 *
	 * @param array $resultArrayData
	 *
	 * @return mixed
	 */
	public function extractLuaDataFromDVData( $resultArrayData ) {
		if ( empty( $resultArrayData ) ) {
			// this key has no value(s). set to null
			return null;
		} elseif ( count( $resultArrayData ) == 1 ) {
			// there was only one semantic value found. reduce the array to this value
			return array_shift( $resultArrayData );
		} else {
			// $key has multiple values. keep the array
			// Note: we do not un-shift it (remember: lua array counting starts with 1), but we defer
			// conversion into a lua table to a later step
			return $resultArrayData;
		}
	}

	/**
	 * Returns current numeric index (and increases it afterwards)
	 *
	 * @uses $numericIndex
	 *
	 * @return int
	 */
	public function getNumericIndex() {
		return $this->numericIndex++;
	}
}
