#!/usr/bin/env python3
"""Read an embedded C2PA manifest locally for the Moodle PHP checker.

Inputs: one local temporary file path. Output: a single JSON object to stdout.
This script intentionally never downloads a remote manifest or OCSP response.
"""

import json
import sys
from pathlib import Path


def emit(state, report=None):
    data = {"state": state}
    if report is not None:
        data["report"] = report
    print(json.dumps(data, ensure_ascii=False, separators=(",", ":")))


def main():
    if len(sys.argv) != 2:
        emit("error")
        return 2

    path = Path(sys.argv[1])
    if not path.is_file() or path.is_symlink():
        emit("error")
        return 1

    try:
        from c2pa import Context, Reader

        context = Context.from_dict({
            "verify": {
                "remote_manifest_fetch": False,
                "ocsp_fetch": False,
            },
        })

        reader = Reader.try_create(str(path), context=context)
        if reader is None:
            emit("absent")
            return 0

        with reader:
            report = json.loads(reader.json())
        if not isinstance(report, dict):
            emit("error")
            return 1

        emit("present", report)
        return 0
    except Exception:
        # The PHP side reports a bounded, generic error: no personal data or
        # untrusted metadata is written to logs or exposed in exceptions.
        emit("error")
        return 1


if __name__ == "__main__":
    sys.exit(main())
