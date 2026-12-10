#!/bin/sh
set -eu
checkout=${1:?Pass the path to a local checkout of the C# reference}
here=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
mkdir "$work/dotnet" "$work/feed"
git -C "$checkout" archive -o "$work/source.tar" 0f8899ff8372f6fd5b0d374a1c6b532b7c4cf92f src tests
tar -xf "$work/source.tar" -C "$work/dotnet"
cp -R "$here/reference" "$work/reference"
dotnet restore "$work/reference/Oracle.csproj" --source "$work/feed" >&2
dotnet build "$work/reference/Oracle.csproj" --no-restore -c Release -o "$work/oracle" >&2
dotnet "$work/oracle/Oracle.dll" "$work/dotnet/tests/Aspose.Imaging.Foss.Tests/TestData"
