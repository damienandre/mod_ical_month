#!/usr/bin/env bash
# Builds the files of a release in dist/, from the last commit and the version in the manifest:
# the ZIP, the version file that Joomla reads to find updates, and the release notes.
set -euo pipefail
cd "$(dirname "$0")/.."

version=$(sed -n 's:.*<version>\(.*\)</version>.*:\1:p' mod_ical_month.xml)
repo=https://github.com/damienandre/mod_ical_month
zip=mod_ical_month-$version.zip

[[ $version =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo "Wrong version in the manifest: '$version'" >&2; exit 1; }

# Browsers keep the old CSS and JavaScript if these versions stay behind.
if grep -o '"version": "[^"]*"' media/joomla.asset.json | grep -vqF "\"$version\""; then
	echo "media/joomla.asset.json does not say $version everywhere" >&2
	exit 1
fi

rm -rf dist
mkdir dist
awk -v title="## $version" '/^## /{found = ($0 == title); next} found' CHANGELOG.md > dist/notes.md
grep -q '[^[:space:]]' dist/notes.md || { echo "CHANGELOG.md has no section '## $version'" >&2; exit 1; }

git archive --format=zip --output="dist/$zip" HEAD
sha512=$(sha512sum "dist/$zip" | cut -d' ' -f1)

cat > dist/updates.xml <<XML
<?xml version="1.0" encoding="UTF-8"?>
<updates>
	<update>
		<name>iCal Month</name>
		<description>Shows public iCalendar feeds, such as Google calendars, in a month view.</description>
		<element>mod_ical_month</element>
		<type>module</type>
		<client>site</client>
		<version>$version</version>
		<infourl title="iCal Month $version">$repo/releases/tag/v$version</infourl>
		<downloads>
			<downloadurl type="full" format="zip">$repo/releases/download/v$version/$zip</downloadurl>
		</downloads>
		<sha512>$sha512</sha512>
		<tags>
			<tag>stable</tag>
		</tags>
		<maintainer>Damien André</maintainer>
		<maintainerurl>https://github.com/damienandre</maintainerurl>
		<targetplatform name="joomla" version="(5|6)\." />
		<php_minimum>8.1</php_minimum>
	</update>
</updates>
XML
echo "$version"
