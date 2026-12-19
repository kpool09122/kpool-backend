"""Environment input is an operator contract, not a copy of stack Outputs."""
import copy
import json
from pathlib import Path
import unittest

import environment

ROOT = Path(__file__).resolve().parents[2] / 'infra/cloudformation'


class EnvironmentTests(unittest.TestCase):
    def test_resolves_outputs_without_transcription_and_preserves_update_settings(self):
        config = json.loads((ROOT / 'environment.example.json').read_text())
        config['inputs']['integration'].pop('MonthlyBudgetUSD', None)
        templates, contract = environment.load_contract(ROOT)
        outputs = {'root': {link['output']: 'live-' + link['output']
                            for link in contract['links'] if link['from'] == 'root'}}
        outputs['root']['QueueUrl'] = 'https://sqs.ap-northeast-1.amazonaws.com/123456789012/work'
        outputs['integration'] = {'AppSecretArn': 'app', 'MigrationSecretArn': 'migration'}
        result = environment.parameters(config, 'integration', templates, contract, outputs,
                                        {'MonthlyBudgetUSD': '250'})
        self.assertEqual(result['DatabaseEndpoint'], 'live-DatabaseEndpoint')
        self.assertEqual(result['MonthlyBudgetUSD'], '250')
        self.assertEqual(result['ProjectName'], config['projectName'])

    def test_rejects_unknown_derived_and_pipeline_owned_inputs(self):
        templates, contract = environment.load_contract(ROOT)
        for stack, name, message in [('runtime', 'ApiDesiredCount', 'Derived input'),
                                     ('runtime', 'VpcId', 'Derived input'),
                                     ('root', 'Typo', 'Unknown input')]:
            config = json.loads((ROOT / 'environment.example.json').read_text())
            config['inputs'][stack][name] = 'unexpected'
            with self.subTest(name=name), self.assertRaisesRegex(ValueError, message):
                environment.validate_config(config, templates, contract)

    def test_rejects_secret_values_for_known_parameters(self):
        templates, contract = environment.load_contract(ROOT)
        for name, definition in [('DbCredential', {'Type': 'String', 'NoEcho': True}),
                                 ('DbPassword', {'Type': 'String'})]:
            secret_templates = copy.deepcopy(templates)
            secret_templates['runtime']['Parameters'][name] = definition
            config = json.loads((ROOT / 'environment.example.json').read_text())
            config['inputs']['runtime'][name] = 'value'
            with self.subTest(name=name), self.assertRaisesRegex(ValueError, 'never secret values'):
                environment.validate_config(config, secret_templates, contract)

    def test_rejects_invalid_runtime_input_offline(self):
        config = json.loads((ROOT / 'environment.example.json').read_text())
        config['inputs']['runtime']['ApiCpu'] = 'invalid'
        templates, contract = environment.load_contract(ROOT)
        with self.assertRaises(ValueError):
            environment.validate_config(config, templates, contract)

    def test_runtime_metadata_uses_real_application_environment_names(self):
        templates, _ = environment.load_contract(ROOT)
        value = templates['integration']['Resources']['RuntimeConfiguration']['Properties']['Value']['Fn::Sub']
        env = json.loads(value)
        self.assertEqual(env['IMAGE_STORAGE_DISK'], 's3')
        self.assertEqual(env['VERIFICATION_DOCUMENTS_DRIVER'], 's3')
        self.assertEqual(env['ADVERTISEMENT_IMAGES_DRIVER'], 's3')
        self.assertEqual(env['AWS_PUBLIC_IMAGES_BUCKET'], '${ImagesBucketName}')
        self.assertEqual(env['AWS_PRIVATE_FILES_BUCKET'], '${FilesBucketName}')
        self.assertEqual(env['IMAGE_BASE_URL'], '${ImageBaseUrl}')
        self.assertEqual(env['QUEUE_CONNECTION'], 'sqs')
        self.assertNotIn('IMAGE_BUCKET', env)
        self.assertNotIn('FILE_BUCKET', env)

    def test_slack_pair_validates_effective_update_values_and_preserves_existing_ids(self):
        templates, contract = environment.load_contract(ROOT)
        outputs = {}
        for link in contract['links']:
            outputs.setdefault(link['from'], {})[link['output']] = 'live-' + link['output']
        config = json.loads((ROOT / 'environment.example.json').read_text())
        config['inputs']['runtime'].update(SlackWorkspaceId='TTEST123', SlackChannelId='CTEST456')
        values = environment.parameters(config, 'runtime', templates, contract, outputs)
        self.assertEqual(values['DatabaseIdentifier'], 'live-DatabaseIdentifier')
        for key in ('SlackWorkspaceId', 'SlackChannelId'):
            broken = copy.deepcopy(config)
            broken['inputs']['runtime'][key] = ''
            with self.assertRaisesRegex(ValueError, 'both be set'):
                environment.parameters(broken, 'runtime', templates, contract, outputs)
        config['inputs']['runtime'].pop('SlackWorkspaceId')
        config['inputs']['runtime']['SlackChannelId'] = 'CNEW789'
        updated = environment.parameters(config, 'runtime', templates, contract, outputs, values)
        self.assertEqual(updated['SlackWorkspaceId'], 'TTEST123')
        self.assertEqual(updated['SlackChannelId'], 'CNEW789')

    def test_missing_required_operator_input_is_rejected_offline(self):
        templates, contract = environment.load_contract(ROOT)
        for stack, name in [('runtime', 'ApiDomainName'), ('runtime', 'NotificationEmail'),
                            ('integration', 'BudgetAlertEmail')]:
            config = json.loads((ROOT / 'environment.example.json').read_text())
            del config['inputs'][stack][name]
            with self.subTest(name=name), self.assertRaisesRegex(ValueError, 'Missing operator input'):
                environment.validate_config(config, templates, contract)


if __name__ == '__main__':
    unittest.main()
