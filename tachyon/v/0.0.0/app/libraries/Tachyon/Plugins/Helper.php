<?php

namespace Tachyon\Plugins;

class Helper
{
	/**
	 * Whether $sString matches one of the space, comma or semicolon separated
	 * values, where * stands for any run of characters. A value matches the
	 * whole string, ignoring case: e-mail addresses and domain names are
	 * compared that way everywhere else. Unanchored, "*@example.com" also
	 * matched "x@example.com.example.net", and "user@example.com" missed
	 * "User@example.com", which got past a black list.
	 */
	static public function ValidateWildcardValues(string $sString, string $sWildcardValues, ?string &$sFoundValue = null) : bool
	{
		$sFoundValue = '';

		$sString = \trim($sString);
		if ('' === $sString) {
			return false;
		}

		$sWildcardValues = \trim($sWildcardValues);
		if ('' === $sWildcardValues) {
			return true;
		}

		if ('*' === $sWildcardValues) {
			$sFoundValue = '*';
			return true;
		}

		$aWildcardValues = \preg_split('/[\\s,;]+/', \preg_replace('/\\*+/', '*', $sWildcardValues));

		foreach ($aWildcardValues as $sItem) {
			if (false === \strpos($sItem, '*')) {
				if (0 === \strcasecmp($sString, $sItem)) {
					$sFoundValue = $sItem;
					return true;
				}
			} else {
				$aItem = \explode('*', $sItem);
				$aItem = \array_map(function ($sItem) {
					return \preg_quote($sItem, '/');
				}, $aItem);

				if (\preg_match('/^'.\implode('.*', $aItem).'$/iD', $sString)) {
					$sFoundValue = $sItem;
					return true;
				}
			}
		}

		return false;
	}
}
