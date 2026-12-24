#!/usr/bin/env python3
"""A release goes out only when its version, its changelog section and the last release agree (tools/release/release.py)."""
import os
import sys
import unittest

sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), '..'))
from release import PUBLIC_LEAVES_OUT, problems, publish_problems  # noqa: E402

LOG = '# Changelog\n\n## v{v} - 2026-12-24\n\n{body}\n\n## v1.0.0 - 2026-12-20\n\n- The first release.\n'


def log(v, body='- Fixed: a user locked out by a reset link gets back in.'):
    return LOG.format(v=v, body=body)


class ReleaseRules(unittest.TestCase):
    def test_a_patch_with_its_section_goes_out(self):
        self.assertEqual(problems(kit={'version': '1.0.1', 'generator_contract': 17}, text=log('1.0.1'), last='1.0.0',
                                  last_kit={'generator_contract': 17}, tags=['v1.0.0']), [])

    def test_the_version_the_changelog_and_the_tag_must_agree(self):
        found = problems(kit={'version': '1.0.1'}, text=log('1.0.2'), last='1.0.0', tags=['v1.0.0'])
        self.assertTrue(any("newest section is v1.0.2" in p for p in found), found)
        self.assertTrue(problems(kit={'version': '1.0.1'}, text=log('1.0.1', body=''), last='1.0.0'))

    def test_a_published_tag_never_moves_and_versions_only_go_up(self):
        self.assertTrue(any('tagged already' in p for p in problems(kit={'version': '1.0.0'}, text=log('1.0.0'), tags=['v1.0.0'])))
        self.assertTrue(any('not newer' in p for p in problems(kit={'version': '0.9.0'}, text=log('0.9.0'), last='1.0.0')))

    def test_a_contract_change_is_a_minor_version_and_is_said(self):
        found = problems(kit={'version': '1.0.1', 'generator_contract': 18}, text=log('1.0.1'), last='1.0.0',
                         last_kit={'generator_contract': 17})
        self.assertTrue(any('at least a minor version' in p for p in found), found)
        self.assertTrue(any('say so' in p for p in found), found)
        self.assertEqual(problems(kit={'version': '1.1.0', 'generator_contract': 18},
                                  text=log('1.1.0', body='- Contract 18: a module declares its record actions.'),
                                  last='1.0.0', last_kit={'generator_contract': 17}), [])

    def test_the_public_repository_takes_only_tagged_final_releases_in_order(self):
        self.assertEqual([], publish_problems('1.0.1', ['1.0.0', '1.0.1'], []))
        self.assertEqual([], publish_problems('1.1.0', ['1.0.1', '1.1.0'], ['1.0.1']))
        self.assertTrue(publish_problems('1.2.0', ['1.0.1'], []))                  # not tagged here
        self.assertTrue(publish_problems('1.0.1', ['1.0.1'], ['1.0.1']))           # never moves
        self.assertTrue(publish_problems('1.0.0', ['1.0.0', '1.0.1'], ['1.0.1']))  # only newer
        self.assertTrue(publish_problems('1.1.0-rc.1', ['1.1.0-rc.1'], []))       # unfinished

    def test_the_public_repository_never_holds_the_product_names(self):
        self.assertIn('tools/product-names.json', PUBLIC_LEAVES_OUT)

    def test_the_first_release_needs_only_its_section(self):
        self.assertEqual(problems(kit={'version': '1.0.0', 'generator_contract': 17},
                                  text='# Changelog\n\n## v1.0.0 - 2026-12-24\n\n- The first release.\n'), [])


if __name__ == '__main__':
    unittest.main()
