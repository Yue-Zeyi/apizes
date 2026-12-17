export function hasPermission(
  userPermissions: string[],
  required?: string
): boolean {
  return !required || userPermissions.includes(required);
}

export function hasAnyPermission(
  userPermissions: string[],
  required?: string[]
): boolean {
  return (
    !required?.length || required.some((item) => userPermissions.includes(item))
  );
}
