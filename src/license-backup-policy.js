// Backup ownership is an abuse deterrent; only a verified identity/server can offer
// strong enforcement. This never deletes, replaces, or withholds user data exports.
const INSTALL_ID = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;

export function exportOwnerForLicense(licenseState) {
  if (!licenseState || licenseState.mode !== 'enforce') return null;
  // Export is never disabled after expiry: retaining a backup is a user safety right.
  if (!licenseState.enabled || !INSTALL_ID.test(licenseState.installationId||'')) {
    throw new Error('مجوز فعال برای ایجاد پشتیبان حساب‌دار وجود ندارد.');
  }
  return licenseState.installationId;
}

// The owner lives INSIDE the password-encrypted and AES-GCM authenticated payload,
// not in an editable, top-level JSON property.
export function assertBackupRestoreAllowed(snapshot, licenseState) {
  if (!licenseState || licenseState.mode !== 'enforce') return true;
  if (!licenseState.enabled || !licenseState.canWrite) {
    throw new Error('برای بازیابی پشتیبان ابتدا اشتراک خود را فعال کنید.');
  }
  const owner=snapshot?.licenseOwnerInstallationId;
  if (!owner || !INSTALL_ID.test(owner)) {
    throw new Error('این پشتیبان قدیمی به حسابی متصل نیست. برای انتقال مجاز به پشتیبانی مراجعه کنید؛ اطلاعات فایل حذف نمی‌شوند.');
  }
  if (owner !== licenseState.installationId) {
    throw new Error('این پشتیبان متعلق به نصب دیگری است. برای انتقال امن به دستگاه/حساب جدید با پشتیبانی هماهنگ کنید.');
  }
  return true;
}
