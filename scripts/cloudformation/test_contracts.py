"""Offline architectural invariants; cfn-lint separately validates AWS schemas.

Checks intentionally inspect policy/resource behavior, not complete golden files.
Mutation tests prove critical guards reject insecure but schema-valid changes.
"""
import copy
import json
from pathlib import Path
import re
import unittest

from cfnlint.decode import decode

ROOT = Path(__file__).resolve().parents[2] / 'infra/cloudformation'


def resources(templates, kind):
    for stack, template in templates.items():
        for name, resource in template.get('Resources', {}).items():
            if resource['Type'] == kind:
                yield stack, name, resource


def serialized(value):
    return json.dumps(value, sort_keys=True)


def statements(role):
    for policy in role.get('Properties', {}).get('Policies', []):
        yield from policy['PolicyDocument']['Statement']


def security_errors(templates):
    errors = []
    for stack, template in templates.items():
        for name, resource in template.get('Resources', {}).items():
            kind, props = resource['Type'], resource.get('Properties', {})
            label = f'{stack}.{name}'

            if kind == 'AWS::RDS::DBInstance':
                if props.get('PubliclyAccessible') is not False:
                    errors.append(f'{label}: RDS must be private')
                if props.get('StorageEncrypted') is not True:
                    errors.append(f'{label}: RDS encryption required')
                if props.get('ManageMasterUserPassword') is not True:
                    errors.append(f'{label}: use managed RDS credentials')
            if kind == 'AWS::S3::Bucket':
                block = props.get('PublicAccessBlockConfiguration', {})
                if any(block.get(key) is not True for key in (
                    'BlockPublicAcls', 'BlockPublicPolicy', 'IgnorePublicAcls', 'RestrictPublicBuckets'
                )):
                    errors.append(f'{label}: all S3 public access blocks required')
                if not props.get('BucketEncryption'):
                    errors.append(f'{label}: S3 encryption required')
            if kind in {'AWS::RDS::DBInstance', 'AWS::S3::Bucket', 'AWS::SQS::Queue',
                        'AWS::SecretsManager::Secret', 'AWS::ElastiCache::ServerlessCache',
                        'AWS::Logs::LogGroup', 'AWS::ECR::Repository', 'AWS::SSM::Parameter',
                        'AWS::ElastiCache::User', 'AWS::ElastiCache::UserGroup'}:
                if resource.get('DeletionPolicy') not in {'Retain', 'Snapshot'}:
                    errors.append(f'{label}: persistent data deletion policy required')
                if resource.get('UpdateReplacePolicy') not in {'Retain', 'Snapshot'}:
                    errors.append(f'{label}: persistent data replacement policy required')
            if kind == 'AWS::EC2::SecurityGroupIngress':
                if props.get('FromPort') in (5432, 6379, 6380) and (
                    not props.get('SourceSecurityGroupId') or props.get('CidrIp') or props.get('CidrIpv6')
                ):
                    errors.append(f'{label}: private data ingress must reference a source SG')
            if kind == 'AWS::EC2::SecurityGroup':
                for ingress in props.get('SecurityGroupIngress', []):
                    if ingress.get('FromPort') in (5432, 6379, 6380) and (
                        not ingress.get('SourceSecurityGroupId') or ingress.get('CidrIp') or ingress.get('CidrIpv6')
                    ):
                        errors.append(f'{label}: private data ingress must reference a source SG')
            if kind == 'AWS::SecretsManager::Secret' and 'SecretString' in props:
                errors.append(f'{label}: secret values must not be embedded')
            if kind == 'AWS::ECS::TaskDefinition':
                for container in props.get('ContainerDefinitions', []):
                    for item in container.get('Environment', []):
                        if re.search(r'PASSWORD|SECRET|TOKEN|APP_KEY', item['Name']):
                            errors.append(f'{label}: sensitive environment must use Secrets references')
        for name, output in template.get('Outputs', {}).items():
            if re.search(r'\{\{resolve:(secretsmanager|ssm-secure):', serialized(output)):
                errors.append(f'{stack}.{name}: resolved secret output forbidden')
        for name, parameter in template.get('Parameters', {}).items():
            if parameter.get('NoEcho') and parameter.get('Default') not in (None, ''):
                errors.append(f'{stack}.{name}: secret default forbidden')
    return errors


def evaluate_rule(node, parameters):
    """Evaluate the small CloudFormation Rules boolean vocabulary used here."""
    if not isinstance(node, dict):
        return node
    if 'Ref' in node:
        return parameters[node['Ref']]
    key, values = next(iter(node.items()))
    values = [evaluate_rule(value, parameters) for value in values]
    if key == 'Fn::Equals':
        return str(values[0]) == str(values[1])
    if key == 'Fn::Not':
        return not values[0]
    if key == 'Fn::And':
        return all(values)
    if key == 'Fn::Or':
        return any(values)
    raise AssertionError(f'Unsupported rule operator: {key}')


def rules_accept(template, overrides):
    values = {name: item.get('Default', '') for name, item in template.get('Parameters', {}).items()}
    values.update({'AWS::Region': 'ap-northeast-1'})
    values.update(overrides)
    for rule in template.get('Rules', {}).values():
        if 'RuleCondition' in rule and not evaluate_rule(rule['RuleCondition'], values):
            continue
        for assertion in rule['Assertions']:
            if not evaluate_rule(assertion['Assert'], values):
                return False
    return True

class CloudFormationContracts(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.templates = {}
        for path in sorted(ROOT.glob('*.yaml')):
            template, errors = decode(str(path))
            if errors:
                raise AssertionError(errors)
            cls.templates[path.stem] = template
        cls.contract = json.loads((ROOT / 'contracts.json').read_text())

    def test_parent_stack_linkage(self):
        parents = set(self.contract['deploymentOrder'])
        seen = set()
        for link in self.contract['links']:
            with self.subTest(link=link):
                self.assertIn(link['from'], parents)
                self.assertIn(link['to'], parents)
                self.assertLess(self.contract['deploymentOrder'].index(link['from']),
                                self.contract['deploymentOrder'].index(link['to']))
                self.assertIn(link['output'], self.templates[link['from']]['Outputs'])
                self.assertIn(link['parameter'], self.templates[link['to']]['Parameters'])
                target = (link['to'], link['parameter'])
                self.assertNotIn(target, seen)
                seen.add(target)

    def test_activation_rules_fail_closed(self):
        template = self.templates['runtime']
        base = {'CertificateArn': 'arn:aws:acm:ap-northeast-1:123456789012:certificate/example'}
        self.assertTrue(rules_accept(template, base))
        for desired in ('ApiDesiredCount', 'WorkerDesiredCount'):
            self.assertFalse(rules_accept(template, {**base, desired: 1}))
        self.assertFalse(rules_accept(template, {**base, 'SchedulerState': 'ENABLED'}))
        self.assertFalse(rules_accept(template, {**base, 'VideoCollectionSchedulerState': 'ENABLED'}))
        self.assertTrue(rules_accept(template, {**base, 'VideoCollectionSchedulerState': 'ENABLED',
                                              'VideoCollectionTaskDefinitionArn': 'scheduler-release:1'}))
        ready = {**base, 'ApiDesiredCount': 1, 'ApiTaskDefinitionArn': 'release:1',
                 'HookArtifactBucket': 'artifact-bucket', 'HookArtifactKey': 'hook.zip',
                 'HookArtifactVersion': 'immutable-version', 'ExternalCanaryAlarmName': 'continuous-smoke'}
        self.assertTrue(rules_accept(template, ready))
        for required in ('ApiTaskDefinitionArn', 'HookArtifactBucket', 'HookArtifactKey',
                         'HookArtifactVersion'):
            with self.subTest(required=required):
                self.assertFalse(rules_accept(template, {**ready, required: ''}))
        self.assertTrue(rules_accept(template, {**base, 'ApiDesiredCount': 1,
                                              'ApiTaskDefinitionArn': 'release:1'}))
        self.assertTrue(rules_accept(template, {**base, 'WorkerDesiredCount': 1,
                                              'WorkerTaskDefinitionArn': 'worker-release:1'}))
        self.assertTrue(rules_accept(template, {**base, 'SchedulerState': 'ENABLED',
                                              'SchedulerTaskDefinitionArn': 'scheduler-release:1'}))
        self.assertFalse(rules_accept(template, {**base, 'ApiCpu': '1024', 'ApiMemory': '1024'}))
        self.assertFalse(rules_accept(template, {**base, 'WorkerCpu': '512', 'WorkerMemory': '512'}))
        for t in self.templates.values():
            if 'TokyoOnly' in t.get('Rules', {}):
                self.assertFalse(rules_accept(t, {**base, 'AWS::Region': 'us-east-1'}))

    def test_security_and_retention(self):
        self.assertEqual(security_errors(self.templates), [])

    def test_sns_topic_policy_statements_have_unique_identifiers(self):
        for stack, name, policy in resources(self.templates, 'AWS::SNS::TopicPolicy'):
            with self.subTest(stack=stack, policy=name):
                statements = policy['Properties']['PolicyDocument']['Statement']
                identifiers = [statement.get('Sid') for statement in statements]
                self.assertTrue(all(identifiers))
                self.assertEqual(len(identifiers), len(set(identifiers)))

    def test_each_queue_rejects_insecure_transport_with_a_single_resource_policy(self):
        storage = self.templates['storage']['Resources']
        queues = {name for name, resource in storage.items() if resource['Type'] == 'AWS::SQS::Queue'}
        covered = set()
        for _, _, policy in resources(self.templates, 'AWS::SQS::QueuePolicy'):
            props = policy['Properties']
            self.assertEqual(len(props['Queues']), 1)
            queue = props['Queues'][0]['Ref']
            for statement in props['PolicyDocument']['Statement']:
                self.assertEqual(statement['Resource'], {'Fn::GetAtt': [queue, 'Arn']})
                self.assertEqual(statement['Effect'], 'Deny')
                self.assertEqual(statement['Action'], 'sqs:*')
                self.assertEqual(statement['Condition'], {'Bool': {'aws:SecureTransport': 'false'}})
            covered.add(queue)
        self.assertEqual(covered, queues)

    def test_mutations_are_rejected(self):
        cases = [
            ('AWS::S3::Bucket', lambda r: r['Properties']['PublicAccessBlockConfiguration'].update(BlockPublicPolicy=False), 'public access'),
            ('AWS::RDS::DBInstance', lambda r: r['Properties'].update(PubliclyAccessible=True), 'private'),
            ('AWS::SQS::Queue', lambda r: r.update(UpdateReplacePolicy='Delete'), 'replacement'),
        ]
        for kind, mutate, message in cases:
            with self.subTest(kind=kind):
                templates = copy.deepcopy(self.templates)
                matches = list(resources(templates, kind))
                self.assertTrue(matches)
                mutate(matches[0][2])
                self.assertTrue(any(message in error for error in security_errors(templates)))

    def test_s3_task_permissions_match_uploads_and_document_existence(self):
        runtime = self.templates['runtime']['Resources']
        for role, expected in (
            ('ApiTaskRole', [('ImagesBucketArn', '/images/*'),
                             ('FilesBucketArn', '/verification-documents/*'),
                             ('FilesBucketArn', '/advertisement-images/*')]),
            ('WorkerTaskRole', [('ImagesBucketArn', '/images/*')]),
        ):
            with self.subTest(role=role):
                grants = list(statements(runtime[role]))
                acl_grants = [s for s in grants if s.get('Action') == 's3:PutObjectAcl']
                self.assertEqual(len(acl_grants), len(expected))
                self.assertEqual(
                    [s['Resource'] for s in acl_grants],
                    [{'Fn::Join': ['', [{'Ref': bucket}, prefix]]}
                     for bucket, prefix in expected],
                )
                for grant in acl_grants:
                    self.assertEqual(grant['Condition'], {
                        'StringEquals': {'s3:x-amz-acl': 'bucket-owner-full-control'},
                    })
                list_grants = [s for s in grants if s.get('Action') == 's3:ListBucket']
                if role == 'ApiTaskRole':
                    self.assertEqual(len(list_grants), 1)
                    self.assertEqual(list_grants[0]['Resource'], {'Ref': 'FilesBucketArn'})
                    # HeadObject supplies no s3:prefix context; a condition breaks missing-key 404s.
                    self.assertNotIn('Condition', list_grants[0])
                else:
                    self.assertEqual(list_grants, [])
                    self.assertNotIn('FilesBucketArn', serialized(grants))

    def test_password_cache_and_role_separation(self):
        runtime = self.templates['runtime']['Resources']
        app = serialized(list(statements(runtime['AppExecutionRole'])))
        migration = serialized(list(statements(runtime['MigrationExecutionRole'])))
        self.assertIn('CacheSecretArn', app)
        self.assertNotIn('CacheSecretArn', migration)
        self.assertNotIn('elasticache:Connect', serialized(self.templates['runtime']))
        self.assertEqual(runtime['MigrationDatabaseIngress']['Properties']['GroupId'],
                         {'Ref': 'DatabaseSecurityGroupId'})
        self.assertEqual(runtime['ApiCacheIngress']['Properties']['GroupId'],
                         {'Ref': 'CacheSecurityGroupId'})
        for resource in self.templates['bootstrap']['Resources'].values():
            if resource['Type'] == 'AWS::IAM::ManagedPolicy':
                policy = json.dumps(resource['Properties']['PolicyDocument'], separators=(',', ':'))
                self.assertLessEqual(len(policy), 6144, 'IAM managed policy size limit')

    def test_foundation_execution_permissions(self):
        bootstrap = self.templates['bootstrap']['Resources']
        regional = bootstrap['FoundationRegionalPolicy']['Properties']['PolicyDocument']['Statement']
        named = bootstrap['FoundationNamedPolicy']['Properties']['PolicyDocument']['Statement']
        global_policy = bootstrap['FoundationGlobalPolicy']['Properties']['PolicyDocument']['Statement']
        by_sid = {s.get('Sid'): s for s in regional + named + global_policy if 'Sid' in s}
        self.assertIn('ec2:GetSecurityGroupsForVpc', by_sid['RegionalFoundation']['Action'])
        self.assertEqual(by_sid['RegionalFoundation']['Condition'],
                         {'StringEquals': {'aws:RequestedRegion': 'ap-northeast-1'}})
        native = by_sid['ManageRuntimeDeployments']
        self.assertEqual(set(native['Action']), {'ecs:ListServiceDeployments',
                         'ecs:DescribeServiceDeployments', 'ecs:StopServiceDeployment'})
        self.assertEqual(len(native['Resource']), 4)
        for resource in native['Resource']:
            self.assertIn('${ProjectName}/${ProjectName}-', serialized(resource))
        nested = by_sid['ManageNestedFoundation']
        self.assertIn('cloudformation:CreateStack', nested['Action'])
        for action in ('CreateChangeSet', 'DescribeChangeSet', 'ExecuteChangeSet', 'DeleteChangeSet', 'ListChangeSets'):
            self.assertIn('cloudformation:' + action, nested['Action'])
        self.assertIn('${FoundationStackName}-*', serialized(nested['Resource']))
        nested_role = by_sid['PassNestedStackExecutionRole']
        self.assertEqual(nested_role['Action'], 'iam:PassRole')
        self.assertEqual(nested_role['Resource'], {'Fn::Sub':
                         'arn:${AWS::Partition}:iam::${AWS::AccountId}:role/${ProjectName}-cloudformation-execution'})
        self.assertEqual(nested_role['Condition'], {'StringEquals':
                         {'iam:PassedToService': 'cloudformation.amazonaws.com'}})
        self.assertEqual(by_sid['ReadPackagedFoundation']['Action'], ['s3:GetObject', 's3:GetObjectVersion'])
        self.assertIn('${FoundationTemplateBucketName}', serialized(by_sid['ReadPackagedFoundation']['Resource']))
        self.assertIn('${FoundationStackName}-*', serialized(by_sid['Buckets']['Resource']))
        self.assertIn('${FoundationWorkQueueName}', serialized(by_sid['NamedRegionalResources']['Resource']))
        self.assertEqual(by_sid['ResolveFoundationCachePassword']['Action'], ['secretsmanager:GetSecretValue'])
        self.assertNotEqual(by_sid['ResolveFoundationCachePassword']['Resource'], '*')
        self.assertEqual(self.templates['data']['Resources']['CacheSecret']['Properties']['Name'],
                         {'Fn::Sub': '${AWS::StackName}-cache'})
        trust = bootstrap['CloudFormationExecutionRole']['Properties']['AssumeRolePolicyDocument']
        self.assertEqual(trust['Statement'][0]['Principal'], {'Service': 'cloudformation.amazonaws.com'})
        for statement in statements(bootstrap['DeploymentRole']):
            self.assertNotIn('cloudformation:CreateStack', statement.get('Action', []))
            if statement.get('Sid') == 'PassApplicationRoles':
                self.assertNotIn('cloudformation-execution', serialized(statement))
                self.assertNotIn('alb-infrastructure', serialized(statement))
        for stack in ('bootstrap', 'root', 'integration'):
            self.assertLessEqual(len(json.dumps(self.templates[stack], separators=(',', ':')).encode()), 51200,
                                 'Documented template-body path must fit CloudFormation limit')

    def test_release_role_passes_only_the_hook_invocation_role_to_ecs(self):
        role = self.templates['bootstrap']['Resources']['DeploymentRole']
        grant = next(item for item in statements(role) if item.get('Sid') == 'PassDeploymentHookRole')
        self.assertEqual(grant['Effect'], 'Allow')
        self.assertEqual(grant['Action'], 'iam:PassRole')
        self.assertEqual(grant['Resource'], {'Fn::Sub': 'arn:${AWS::Partition}:iam::${AWS::AccountId}:role/${ProjectName}-hook-invocation'})
        self.assertEqual(grant['Condition'], {'StringEquals': {'iam:PassedToService': 'ecs.amazonaws.com'}})

    def test_private_dns_endpoint_execution_permission(self):
        runtime = self.templates['runtime']['Resources']
        endpoint = runtime['Ec2Endpoint']['Properties']
        self.assertTrue(endpoint['PrivateDnsEnabled'])
        self.assertEqual(endpoint['SubnetIds'], {'Ref': 'PrivateSubnetIds'})
        self.assertIn('${ProjectName}-hook-execution', serialized(endpoint['PolicyDocument']))
        self.assertIn('ec2:DescribeSubnets', serialized(runtime['HookExecutionRole']))
        bootstrap = self.templates['bootstrap']['Resources']
        role = bootstrap['CloudFormationExecutionRole']['Properties']
        grants = []
        for policy_ref in role['ManagedPolicyArns']:
            policy = bootstrap[policy_ref['Ref']]['Properties']['PolicyDocument']
            for statement in policy['Statement']:
                actions = statement.get('Action', [])
                if isinstance(actions, str):
                    actions = [actions]
                if statement.get('Effect') == 'Allow' and 'route53:AssociateVPCWithHostedZone' in actions:
                    grants.append(statement)
        self.assertTrue(grants, 'CloudFormation must be able to associate endpoint private DNS')
        for grant in grants:
            self.assertNotIn('aws:RequestedRegion', serialized(grant.get('Condition', {})))
            self.assertEqual(grant['Resource'], {'Fn::Sub': 'arn:${AWS::Partition}:route53:::hostedzone/*'})

    def test_oidc_and_deployment_iam(self):
        deployment_roles = []
        for _, name, role in resources(self.templates, 'AWS::IAM::Role'):
            trust = serialized(role['Properties']['AssumeRolePolicyDocument'])
            if 'sts:AssumeRoleWithWebIdentity' not in trust:
                continue
            deployment_roles.append(role)
            self.assertIn('token.actions.githubusercontent.com:aud', trust)
            self.assertIn('sts.amazonaws.com', trust)
            self.assertIn('token.actions.githubusercontent.com:sub', trust)
            self.assertIn('environment:', trust)
            self.assertIn('StringEquals', trust)
            for statement in statements(role):
                if statement.get('Effect') != 'Allow':
                    continue
                actions = statement['Action']
                if isinstance(actions, str):
                    actions = [actions]
                for action in actions:
                    service, operation = action.lower().split(':')
                    self.assertNotIn(service, ['*', 'rds', 'elasticache', 'ec2'])
                    self.assertNotEqual(operation, '*')
                    if service == 'cloudformation':
                        self.assertIn(operation, ['describestacks'])
                    if service == 'iam':
                        self.assertEqual(operation, 'passrole')
                        self.assertNotEqual(statement['Resource'], '*')
                        self.assertIn('iam:PassedToService', serialized(statement.get('Condition', {})))
                    if service == 's3':
                        self.assertNotIn(operation, ['putbucketpolicy', 'putbucketacl', '*'])
        self.assertTrue(deployment_roles, 'An OIDC release role must be checked')

if __name__ == '__main__':
    unittest.main()
