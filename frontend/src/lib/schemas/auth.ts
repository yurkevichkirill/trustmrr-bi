import { z } from "zod";

/** Правила совпадают с валидацией backend (LoginRequest, RegisterRequest). */
export const emailField = z
  .string()
  .trim()
  .min(1, "Введите email")
  .max(180, "Не более 180 символов")
  .pipe(z.email("Некорректный адрес электронной почты"));

export const loginSchema = z.object({
  email: emailField,
  password: z.string().min(1, "Введите пароль"),
});
export type LoginValues = z.infer<typeof loginSchema>;

/** Пароль: 8–72 символа, обязательно буквы и цифры (как регулярное выражение на backend). */
export const passwordField = z
  .string()
  .min(8, "Не менее 8 символов")
  .max(72, "Не более 72 символов")
  .regex(/^(?=.*\p{L})(?=.*\d).+$/u, "Пароль должен содержать буквы и цифры");

export const registerSchema = z
  .object({
    email: emailField,
    fullName: z.string().trim().min(2, "Не менее 2 символов").max(120, "Не более 120 символов"),
    password: passwordField,
    confirm: z.string().min(1, "Повторите пароль"),
  })
  .refine((v) => v.password === v.confirm, { message: "Пароли не совпадают", path: ["confirm"] });
export type RegisterValues = z.infer<typeof registerSchema>;
