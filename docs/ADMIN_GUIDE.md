# Website administration

## Sign in

1. Open [the local administration panel](http://127.0.0.1:8000/admin).
2. Enter the website administrator email and password from your password manager.
3. Select **Sign in**. On narrow screens, open the menu to see the sections.
4. Select **Log out** in the sidebar when you finish.

Use **View website** to open the public site. **Products**, **Categories** and
**Inquiries** show what each section will contain. Editing and inquiry handling
are reserved for later phases. There is no public registration page.

## First administrator on a new installation

The initial local administrator already exists. The following instructions
are for a new installation with its own database and no administrator.
Open PowerShell in the project root. Check the environment and database
before applying any pending migrations.

```powershell
$php = 'C:\tools\php84\php.exe'
& $php artisan migrate:status
& $php artisan app:create-admin
```

The first command reads migration status. The second writes one user record
and refuses to run once an administrator exists. It requests a name, an unused
email and a password twice. Use a unique password generated in your password
manager. The password is hidden as you type. It must be at least 16 characters
and at most 72 bytes. Keep it separate from the database account and never
send it through chat or put it in a shell command.

Only users explicitly marked as administrators can enter this panel.
Filament's generic user creation command does not assign this permission.
If you lose access, contact the project maintainer. No email recovery service
has been configured.
