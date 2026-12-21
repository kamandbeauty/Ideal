export type SecretaryPermissions = { can_book: string; can_attend: string };

export function secretaryPermissionLabel(permissions: SecretaryPermissions): string {
  const labels = ['مشاهده برنامه'];
  if (Number(permissions.can_book) === 1) labels.push('ثبت نوبت');
  if (Number(permissions.can_attend) === 1) labels.push('ثبت حضور');
  return labels.join('، ');
}
