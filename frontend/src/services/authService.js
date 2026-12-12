import api from "../api/axios";
import { storage } from "../utils/storage";

export async function login({ email, password, remember = true }) {
  const { data } = await api.post("/auth/login", {
    email: email.trim().toLowerCase(),
    password,
    remember,
  });

  // An admin with two-factor on gets a challenge instead of a session.
  if (data.twoFactorRequired) {
    return data;
  }

  storage.setSession(
    {
      token: data.token,
      user: data.user,
    },
    { remember },
  );

  return data;
}

export async function verifyTwoFactor({ challenge, code, remember = true }) {
  const { data } = await api.post("/auth/two-factor", {
    challenge,
    code: code.trim(),
  });

  storage.setSession(
    {
      token: data.token,
      user: data.user,
    },
    { remember },
  );

  return data;
}

export async function register(data) {
  const { data: result } = await api.post("/auth/register", data);

  return result;
}

export async function logout() {
  try {
    await api.post("/auth/logout");
  } finally {
    storage.clearSession();
  }
}

export async function getCurrentUser() {
  const { token, user } = storage.getSession();

  if (!token) {
    return null;
  }

  try {
    const { data } = await api.get("/auth/me");

    return data.user;
  } catch (error) {
    if (error.status === 401 || error.status === 403) {
      storage.clearSession();

      return null;
    }

    // If the server is temporarily unreachable, retain the saved session.
    return user;
  }
}

// The server answers 202 for every email, so an error here is a real problem
// (offline, rate limited) and is shown to the person.
export async function requestPasswordReset(email) {
  await api.post("/auth/forgot-password", {
    email: email.trim().toLowerCase(),
  });
}

// Like the password reset, the server answers 202 whether or not the account exists.
export async function resendVerificationEmail(email) {
  await api.post("/auth/verification-email", {
    email: email.trim().toLowerCase(),
  });
}

export async function resetPassword({ token, email, password, password_confirmation }) {
  const { data } = await api.post("/auth/reset-password", {
    token,
    email: email.trim().toLowerCase(),
    password,
    password_confirmation,
  });

  return data;
}
