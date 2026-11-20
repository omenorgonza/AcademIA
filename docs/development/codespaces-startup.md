# Codespaces local preview

The `.devcontainer` configuration starts the React demo (5173) and Symfony health API (8000) on each Codespace start, after setup has installed dependencies. The VS Code Ports panel shows the forwarded private URLs.

Commands to inspect:
```bash
curl -i http://127.0.0.1:8000/api/health
curl -I http://127.0.0.1:5173/
docker compose -f .devcontainer/compose.yaml ps
```

If the Docker command is unavailable, rebuild the devcontainer after pulling the branch to enable the Docker-outside-of-Docker feature. The Docker engine runs on the Codespace host.

Log files:
- `/tmp/academia-api.log`
- `/tmp/academia-frontend.log`

**Never set Codespaces ports to public or upload real minors' records** until authentication, parental consent and authorization have been completed and audited.
