#!/usr/bin/env python3
"""Fail when line coverage of the plugin classes is below a threshold.

Usage: check_coverage.py CLOVER_XML [MINIMUM_PERCENT]
"""
import sys
import xml.etree.ElementTree as ET


def main() -> int:
    path = sys.argv[1]
    minimum = float(sys.argv[2]) if len(sys.argv) > 2 else 80.0
    covered = total = 0
    for node in ET.parse(path).iter('file'):
        name = node.get('name', '')
        if '/classes/' not in name or '/integracao/' not in name:
            continue
        for line in node.findall('line'):
            if line.get('type') != 'stmt':
                continue
            total += 1
            covered += int(line.get('count', '0')) > 0
    if total == 0:
        print('No plugin class statements found in the coverage report.')
        return 1
    percent = 100.0 * covered / total
    print(f'Line coverage of classes/: {covered}/{total} = {percent:.1f}% (minimum {minimum:.1f}%)')
    return 0 if percent >= minimum else 1


if __name__ == '__main__':
    sys.exit(main())
