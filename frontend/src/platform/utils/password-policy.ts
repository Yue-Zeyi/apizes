export const PASSWORD_POLICY_TEXT =
  '至少 12 位，并同时包含大写字母、小写字母、数字和符号';

export const validateStrongPassword = (
  password: string,
  identifiers: Array<string | null | undefined> = []
): string | null => {
  if (Array.from(password).length < 12 || Array.from(password).length > 128) {
    return `密码需要${PASSWORD_POLICY_TEXT}`;
  }
  if (
    !/[a-z]/.test(password) ||
    !/[A-Z]/.test(password) ||
    !/[0-9]/.test(password) ||
    !/[^A-Za-z0-9\s]/.test(password) ||
    /\s/.test(password)
  ) {
    return `密码需要${PASSWORD_POLICY_TEXT}，且不能包含空格`;
  }

  const normalizedPassword = password.toLocaleLowerCase();
  const normalizedIdentifiers = identifiers.flatMap((value) => {
    const normalized = String(value || '')
      .trim()
      .toLocaleLowerCase();
    const localPart = normalized.includes('@') ? normalized.split('@')[0] : '';
    return [normalized, localPart].filter((item) => item.length >= 3);
  });
  if (
    normalizedIdentifiers.some((identifier) =>
      normalizedPassword.includes(identifier)
    )
  ) {
    return '密码不能包含用户名、邮箱或手机号等账户标识';
  }

  return null;
};

export default validateStrongPassword;
