<div class="field">
    <label for="new-admin-password">New password</label>
    <div class="password-field">
        <input id="new-admin-password" name="password" type="password" autocomplete="new-password" required minlength="12" maxlength="128" data-max-bytes="<?= in_array('argon2id', password_algos(), true) ? 512 : 72 ?>" aria-describedby="admin-password-help">
        <button type="button" data-toggle-password="new-admin-password" aria-label="Show new password">Show</button>
    </div>
    <small id="admin-password-help">Use a password or passphrase of at least 12 characters.</small>
</div>
<div class="field">
    <label for="confirm-admin-password">Confirm new password</label>
    <div class="password-field">
        <input id="confirm-admin-password" name="password_confirmation" type="password" autocomplete="new-password" required minlength="12" maxlength="128">
        <button type="button" data-toggle-password="confirm-admin-password" aria-label="Show password confirmation">Show</button>
    </div>
</div>
