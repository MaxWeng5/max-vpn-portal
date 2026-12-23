# Project boundary agreed with the owner

- This checkout is the friends portal only. The owner's existing personal
  sing-box/Reality service is protected: never migrate, edit, delete or restart it.
- Work locally in this checkout. Do not modify the sibling upstream snapshot.
- VPS writes, service installation, firewall changes, DNS changes and deployment
  require a concrete plan and the owner's explicit authorization for that stage.
- Do not run upstream install/uninstall scripts, mount host service directories,
  give the website SSH/Docker-socket access, or reuse personal node credentials.
- Tests must use synthetic credentials, a disposable database, and mock node APIs.
  Keep execution tests offline. Dependency downloads may access package registries.
- Report exactly which checks ran. An API mock is not proof of real Xray connection
  termination; a periodic traffic cap is not a hard provider billing limit.
- Preserve per-stage review: finish the currently authorized local increment,
  report the result and remaining deployment gates before moving to live infrastructure.
