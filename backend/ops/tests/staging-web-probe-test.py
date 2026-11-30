#!/usr/bin/env python3
"""Local template checks; injected HTTPS/REMOTE_USER are NOT real host auth proof."""
import argparse
import hashlib
import http.client
import json
import os
from pathlib import Path
import secrets
import shutil
import socket
import stat
import subprocess
import tempfile
import time


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--php', default=shutil.which('php'))
    args = parser.parse_args()
    if not args.php:
        raise SystemExit('Specify --php with the local PHP binary.')
    ops = Path(__file__).resolve().parents[1]
    template = (ops / 'staging-web-probe.template.php').read_text()
    checks = 0

    def check(condition, message):
        nonlocal checks
        assert condition, message
        checks += 1

    with tempfile.TemporaryDirectory(prefix='anbar-staging-web-test-') as temporary:
        base = Path(temporary)
        public = base / 'public'
        private = base / 'private'
        public.mkdir(mode=0o700)
        private.mkdir(mode=0o700)
        config_file = private / 'probe-config.json'
        collector = private / 'RuntimeProbe.php'
        shutil.copyfile(ops / 'RuntimeProbe.php', collector)
        state_file = private / 'synthetic-server-state.json'
        token = secrets.token_hex(32)
        now = int(time.time())
        config = {
            'schema': 1,
            'token_sha256': hashlib.sha256(token.encode()).hexdigest(),
            'issued_at': now - 1,
            'expires_at': now + 899,
            'remote_user': 'synthetic-web-auth-user',
            'private_directory': str(private),
            'public_roots': [str(public)],
            'collector_file': str(collector),
        }
        state = {'https': 'on', 'remote_user': config['remote_user']}

        def write_config(value=None, mode=0o600):
            config_file.write_text(json.dumps(config if value is None else value))
            config_file.chmod(mode)

        def write_state(value=None):
            state_file.write_text(json.dumps(state if value is None else value))
            state_file.chmod(0o600)

        write_config()
        write_state()
        (public / 'disabled.php').write_text(template)
        active = template.replace('/REPLACE_WITH_PRIVATE_CONFIG_FILE', str(config_file))
        (public / 'probe.php').write_text(active)
        # This private router injects FIXED synthetic server state for tests.
        # It is not a deployable authentication mechanism or request-header trust.
        router = private / 'test-router.php'
        quote = lambda value: "'" + str(value).replace('\\', '\\\\').replace("'", "\\'") + "'"
        router.write_text("<?php\n"
            "$state = json_decode(file_get_contents(" + quote(state_file) + "), true);\n"
            "unset($_SERVER['HTTPS'], $_SERVER['REMOTE_USER']);\n"
            "if (isset($state['https'])) { $_SERVER['HTTPS'] = $state['https']; }\n"
            "if (isset($state['remote_user'])) { $_SERVER['REMOTE_USER'] = $state['remote_user']; }\n"
            "return false;\n")
        router.chmod(0o600)
        with socket.socket() as sock:
            sock.bind(('127.0.0.1', 0))
            port = sock.getsockname()[1]
        server = subprocess.Popen(
            [args.php, '-S', f'127.0.0.1:{port}', '-t', str(public), str(router)],
            stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
        )

        def request(path='/probe.php', method='POST', headers=None, payload='{}'):
            selected = {'Content-Type': 'application/json', 'X-Anbar-Probe-Token': token}
            if headers:
                for key, value in headers.items():
                    if value is None:
                        selected.pop(key, None)
                    else:
                        selected[key] = value
            connection = http.client.HTTPConnection('127.0.0.1', port, timeout=3)
            connection.request(method, path, payload, selected)
            response = connection.getresponse()
            result = response.status, response.read(), dict(response.getheaders())
            connection.close()
            return result

        def file_names():
            return {str(path.relative_to(base)) for path in base.rglob('*')}

        def denied(label, **kwargs):
            before = file_names()
            status, body, headers = request(**kwargs)
            check(status == 404 and body == b'', label + ': uniform empty 404')
            check(file_names() == before, label + ': no report/marker created')
            check('no-store' in headers.get('Cache-Control', ''), label + ': no-store')

        try:
            for attempt in range(40):
                try:
                    request('/disabled.php', method='GET')
                    break
                except (ConnectionRefusedError, ConnectionResetError):
                    time.sleep(0.05)
            else:
                raise RuntimeError('Local PHP test server did not start.')
            denied('disabled default template', path='/disabled.php')
            denied('GET never runs a probe', method='GET')
            denied('missing token', headers={'X-Anbar-Probe-Token': None})
            denied('wrong token', headers={'X-Anbar-Probe-Token': '0' * 64})
            denied('query token is not authentication', path='/probe.php?token=' + token,
                   headers={'X-Anbar-Probe-Token': None})
            write_state({'https': 'on'})
            denied('header cannot supply webserver identity', headers={
                'Remote-User': config['remote_user'], 'Authorization': 'Basic synthetic',
                'X-Remote-User': config['remote_user'],
            })
            write_state({'https': 'off', 'remote_user': config['remote_user']})
            denied('forwarded header cannot supply HTTPS', headers={'X-Forwarded-Proto': 'https'})
            write_state({'https': 'on', 'remote_user': 'different-synthetic-user'})
            denied('another webserver identity is rejected')
            write_state()
            write_config(dict(config, issued_at=now - 1000, expires_at=now - 100))
            denied('expired token')
            write_config(dict(config, expires_at=now + 3600))
            denied('token lifetime over fifteen minutes')
            write_config(mode=0o644)
            denied('config must be private')
            write_config()
            private.chmod(0o755)
            denied('report directory must be private')
            private.chmod(0o700)
            write_config(dict(config, private_directory=str(public)))
            denied('report directory cannot be public')
            write_config(dict(config, public_roots=[str(private), str(public)]))
            denied('config and collector cannot sit under any declared docroot')
            write_config()
            outsider = str(base / 'must-not-be-written')
            payload = json.dumps({'private_dir': outsider, 'collector_file': outsider, 'token': 'ignored'})
            status, body, headers = request('/probe.php?private_directory=' + outsider, payload=payload)
            check(status == 200, 'authorized bounded probe runs')
            result = json.loads(body)
            check(set(result) == {'run_id', 'pass'}, 'HTTP reveals only run identifier and pass boolean')
            check(isinstance(result['pass'], bool), 'pass is an explicit boolean')
            check(len(result['run_id']) == 32 and all(c in '0123456789abcdef' for c in result['run_id']), 'run id is random hex')
            check(token.encode() not in body and str(base).encode() not in body, 'HTTP has no token or private path')
            check(not Path(outsider).exists(), 'unknown body/query fields cannot change output path')
            reports = list(private.glob('anbar-g0-web-report-*.json'))
            check(len(reports) == 1, 'one new private report is written')
            report_file = reports[0]
            check(stat.S_IMODE(report_file.stat().st_mode) == 0o600, 'report mode is 0600')
            report_text = report_file.read_text()
            report = json.loads(report_text)
            check(report['runtime']['sapi'] == 'cli-server', 'report identifies the actual local test Web SAPI')
            check(report['private_path_probe']['cleanup_passed'] is True, 'synthetic marker is removed')
            check(token not in report_text and str(base) not in report_text, 'private report remains allowlisted')
            original = report_file.read_bytes()
            status2, body2, _ = request()
            check(status2 == 200 and json.loads(body2)['run_id'] != result['run_id'], 'second authorized run gets a different report name')
            check(report_file.read_bytes() == original, 'previous report is never overwritten')
            check(not list(private.glob('.anbar-g0-probe-*')), 'no synthetic markers remain')
        finally:
            server.terminate()
            server.wait(timeout=5)
    print(json.dumps({'suite': 'staging-web-probe-template', 'checks': checks, 'failures': 0,
                      'auth_evidence': 'synthetic server state only; actual cPanel HTTPS/auth NOT RUN'}))


if __name__ == '__main__':
    main()
