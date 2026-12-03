import glob
import re
import sys
import os

def check_api_contract():
    base_dir = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
    js_files = [os.path.join(base_dir, 'src', 'services', 'adminer-api.js')] + sorted(
        glob.glob(os.path.join(base_dir, 'src', 'services', 'api', '*.js'))
    )
    php_file = os.path.join(base_dir, 'plugin', 'management_console', 'db', 'services.php')

    js_endpoints = set()
    for js_file in js_files:
        with open(js_file, 'r') as f:
            js_content = f.read()
        js_endpoints.update(re.findall(r"MoodleApi\.call\(['\"]([^'\"]+)['\"]", js_content))

    with open(php_file, 'r') as f:
        php_content = f.read()

    php_defined = re.findall(r"'([^']+)'\s*=>\s*\[\s*'classname'", php_content)
    php_defined = set(php_defined)

    php_registered_match = re.search(r"'functions'\s*=>\s*\[(.*?)\]", php_content, re.DOTALL)
    php_registered = []
    if php_registered_match:
        php_registered = re.findall(r"'([^']+)'", php_registered_match.group(1))
    php_registered = set(php_registered)

    errors = []

    for ep in sorted(js_endpoints):
        if ep not in php_defined:
            # Maybe it's a core WS function like core_webservice_get_site_info
            if not ep.startswith('tool_management_console_'):
                continue
            errors.append(f"JS calls endpoint '{ep}' which is not defined in services.php ($functions array).")
        if ep not in php_registered:
            errors.append(f"JS calls endpoint '{ep}' which is not registered in services.php ($services array).")

    for ep in sorted(php_defined):
        if ep not in js_endpoints:
            errors.append(f"Endpoint '{ep}' is defined in services.php ($functions array) but not called in JS.")
        if ep not in php_registered:
            errors.append(f"Endpoint '{ep}' is defined in services.php ($functions array) but not registered in $services array.")

    if errors:
        print("API Contract Test FAILED:")
        for err in errors:
            print(" - " + err)
        sys.exit(1)
    else:
        print("API Contract Test PASSED.")
        sys.exit(0)

if __name__ == "__main__":
    check_api_contract()
