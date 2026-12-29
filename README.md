# Trace IC

Acortador de enlaces, generador de QR y registro de clics hacia WhatsApp para campañas y canales digitales del Instituto Continental (`https://trace.icontinental.edu.pe`).

- **Frontend (`/app`):** React + TypeScript + Vite
- **Backend (`/{slug}` y `/api`):** PHP 8 (PDO) + MySQL en cPanel

Para armar el paquete de subida a cPanel (`deploy-cpanel/`):

```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\build-cpanel.ps1
```

## Documentación

- [Documentación Técnica (HTML)](docs/DOCUMENTACION_TECNICA.html)
