# Review 1 — Codespaces preview connectivity

- Identified frontend dev script binding to loopback `127.0.0.1`, which is not suitable for forwarding the dev-server port from a container.
- Changed Vite binding to `0.0.0.0`, fixed port 5173 and enabled `--strictPort` to fail rather than silently choosing another port.
- Added an HTTP smoke test to CI to verify that the dev server responds and serves the React mount point.
- No security-sensitive routes, identities, resources or application domain code modified.
- A reported HTTP 500 is **not explained** by this binding change. It must be diagnosed from the failing URL, actual response and server logs; do not claim resolved.

Review 1 complete, pending final CI.
