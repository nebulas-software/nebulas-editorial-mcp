"""Run from repository root. Only synthetic content goes to ephemeral WordPress."""
import base64
import json
import sys
from pathlib import Path
import shutil
import subprocess
import tempfile

package = Path(subprocess.check_output([sys.executable, "package_plugin.py"], text=True).strip())
encoded = base64.b64encode(package.read_bytes()).decode()
plugin = "nebulas-editorial-mcp/nebulas-editorial-mcp.php"
steps = [
    dict(step="runPHP", code="""<?php
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
WP_Filesystem();
file_put_contents('/tmp/nebulas-editorial-mcp.zip', base64_decode('%s'));
if (true !== unzip_file('/tmp/nebulas-editorial-mcp.zip', WP_PLUGIN_DIR)) exit(1);
""" % encoded),
    dict(step="activatePlugin", pluginPath=plugin),
    dict(step="runPHP", code=Path("tests/playground.php").read_text() + Path("tests/workflow.inc").read_text()),
]
marker = "$expiry = call_tool"
steps[-1]["code"] = steps[-1]["code"].replace(marker, Path("tests/editorial.inc").read_text(encoding="utf8") + "\n" + Path("tests/connect.inc").read_text(encoding="utf8") + "\n" + Path("tests/oauth.inc").read_text() + "\n" + marker)
if "--delivery" in sys.argv:
    marker = "$expiry = call_tool"
    assert marker in steps[-1]["code"]
    steps[-1]["code"] = steps[-1]["code"].replace(marker, Path("tests/delivery.inc").read_text() + "\n" + marker)
    # No front-end page load. Wait outside WordPress in short PHP requests.
    steps.extend([dict(step="runPHP", code='''<?php
$due = json_decode(file_get_contents('/tmp/delivery.json'),true)[0];
$wait = min(15, $due + 2 - time());
if ($wait > 0) sleep($wait);
''') for _ in range(22)])
    steps.extend([
        dict(step="runPHP", code='''<?php
define('DISABLE_WP_CRON', true);
require '/wordpress/wp-load.php';
list($due,$posts) = json_decode(file_get_contents('/tmp/delivery.json'),true);
if (time() <= $due || get_post_status($posts['deliver']) !== 'future'
    || get_post_status($posts['cancel']) !== 'draft') {
    echo 'Failed assertion before cron ' . time() . '/' . $due;
    exit(1);
}
'''),
        dict(step="runPHP", code="<?php require '/wordpress/wp-cron.php';"),
        dict(step="runPHP", code=Path("tests/after-cron.php").read_text()),
    ])
for client in ("chatgpt", "grok", "claude"):
    for decision in ("form", "deny", "allow"):
        code = Path("tests/consent.php").read_text().replace("TEST_CLIENT", client).replace("TEST_DECISION", decision)
        steps.append(dict(step="runPHP", code=code))
steps.append(dict(step="runPHP", code='''<?php
foreach (array('chatgpt','grok','claude') as $client) foreach (array('form','deny','allow') as $decision) {
    if (!file_exists('/tmp/nem-'.$client.'-'.$decision.'-ok')) {
        echo 'Failed assertion consent ' . $decision;
        exit(1);
    }
}
'''))
with tempfile.TemporaryDirectory() as temp:
    blueprint = Path(temp, "test.json")
    blueprint.write_text(json.dumps(dict(steps=steps)))
    report = Path(temp, "report")
    report.mkdir()
    subprocess.run([shutil.which("npx.cmd") or shutil.which("npx"), "--yes",
                    "@wp-playground/cli@3.1.73", "run-blueprint",
                    "--mount-dir", str(report), "/acceptance",
                    "--blueprint", str(blueprint)], check=True)
    if "--delivery" in sys.argv:
        print((report / "delivery.json").read_text())
