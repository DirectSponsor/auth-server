# User Deletion Scripts

These scripts handle complete user account deletion across the DirectSponsor ecosystem.

## Overview

When a user requests account deletion (for GDPR compliance or personal preference), their data must be removed from:
1. DirectSponsor.net - Profile and fundraising data
2. RoflFaucet - Gaming profile and balance
3. Auth Server - Authentication credentials and sessions

## Scripts

### 1. delete-user.sh
Cleans up site data from DirectSponsor and RoflFaucet.

```bash
./delete-user.sh <username>
```

**What it does:**
- Deletes user's profile file (`{id}-{username}.txt`)
- Removes entire projects directory (`/projects/{username}/`)
- Cleans up RoflFaucet profile if it exists

**Requirements:**
- SSH access to RN1 server
- Proper SSH key configuration

### 2. delete-auth-user.php
Removes user from the authentication database.

```bash
php delete-auth-user.php <username>
```

**What it does:**
- Deletes user record from `users` table
- Removes session data
- Cleans up tokens and roles

**Requirements:**
- Database credentials configured in script
- Proper database permissions

## Usage Flow

1. **First**: Run `delete-user.sh` to remove site data
2. **Then**: Run `delete-auth-user.php` to remove auth data
3. **Verify**: User can no longer log in to any site

## Important Notes

- **Order matters**: Always delete site data BEFORE auth data
- **No undo**: Deletion is permanent - consider backing up data first
- **Foreign keys**: Deleting auth data first may cause errors
- **Logs**: Consider logging deletions for audit purposes

## Configuration

### Database Settings
Edit `delete-auth-user.php` to match your database:
```php
$db_config = [
    'host' => 'localhost',
    'dbname' => 'your_db_name',
    'username' => 'your_db_user',
    'password' => 'your_db_password'
];
```

### Table Names
Update the `$tables` array in `delete-auth-user.php` to match your actual table names.

## Security Considerations

- Scripts should be run by trusted administrators only
- Consider adding confirmation prompts
- Log all deletions for audit trail
- Restrict file permissions (chmod 700)

## Future Enhancements

- [ ] Add confirmation prompts
- [ ] Create backup before deletion
- [ ] Add dry-run mode
- [ ] Implement logging system
- [ ] Add web interface for admins
