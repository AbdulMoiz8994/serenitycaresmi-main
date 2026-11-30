"""Local sandbox runner for the SSHC orchestrator (no AWS, no Slack, sample CSVs only)."""
import os, sys, logging, runpy
HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.join(HERE, "sshc-orchestrator-main")  # unzip sshc-orchestrator-main.zip next to this file
SB = os.path.join(HERE, "sandbox")
os.environ.update({
    "SSHC_DATA_DIR": os.path.join(ROOT, "data"),
    "SSHC_AUDIT_DIR": os.path.join(SB, "audit"),
    "SSHC_DOCSTORE_DIR": os.path.join(SB, "docstore"),
    "SSHC_STATE_DIR": os.path.join(SB, "state"),
    "SSHC_REPORTS_DIR": os.path.join(SB, "reports"),
})
for k in ("AWS_PROFILE", "AWS_ACCESS_KEY_ID", "AWS_SECRET_ACCESS_KEY", "SOFTWARE_API_URL", "SOFTWARE_API_KEY", "SLACK_BOT_TOKEN"):
    os.environ.pop(k, None)
if os.environ.get("LOCAL_API_URL"):
    os.environ["SOFTWARE_API_URL"] = os.environ["LOCAL_API_URL"]
    os.environ["SOFTWARE_API_KEY"] = os.environ.get("LOCAL_API_KEY", "")
_FH = logging.FileHandler
logging.FileHandler = lambda p, *a, **k: _FH(os.path.join(SB, "logs", "orchestrator.log"), *a, **k)
sys.path.insert(0, ROOT)
os.chdir(ROOT)
sys.argv = ["orchestrator.py"] + sys.argv[1:]
runpy.run_path(os.path.join(ROOT, "orchestrator.py"), run_name="__main__")
