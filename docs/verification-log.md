# Verification log

Real runs are executed by GitHub Actions (`.github/workflows/verify.yml`)
from a clean checkout: PHP 8.3 + Composer create a stock Laravel 11 app,
the workspace overlay is applied, SQLite is seeded with 10,000 orders,
then the verifier runs against the baseline (functional checks pass,
performance checks fail) and again after `solution/apply.sh` +
index migration (all checks pass). Raw stdout for every step is uploaded
as the `verification-logs` artifact on each run:
`setup.log`, `verify-baseline.log`, `verify-solution.log`,
`frontend-baseline.log`, `frontend-solution.log`.

The first green run's key lines are pasted below once available, with the
run URL and commit SHA. (Placeholder until the first CI run completes —
see the repository's Actions tab for the live evidence.)
