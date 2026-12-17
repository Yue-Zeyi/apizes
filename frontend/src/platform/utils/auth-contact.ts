const registrationContactPayload = (
  emailValue: string,
  phoneValue: string
): { email?: string; phone?: string } => {
  const email = emailValue.trim();
  const phone = phoneValue.trim();
  if (!email && !phone) throw new Error('请至少填写手机号或邮箱');
  return {
    ...(email ? { email } : {}),
    ...(phone ? { phone } : {}),
  };
};

export default registrationContactPayload;
