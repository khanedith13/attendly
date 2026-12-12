import { useCallback, useEffect, useMemo, useState } from "react";
import { ApiError } from "../api/ApiError";
import * as authService from "../services/authService";
import { AuthContext } from "./AuthContext";
import { refreshPublicSettings } from "../services/settings";

const accountLabel = { student: "a student", organizer: "an organizer", admin: "an admin" };

export default function AuthProvider({ children }) {
  const [user, setUser] = useState(null);
  const [loading, setLoading] = useState(true);

  // On first load, restore the session (if any) from storage.
  useEffect(() => {
    refreshPublicSettings();

    authService
      .getCurrentUser()
      .then(setUser)
      .finally(() => setLoading(false));
  }, []);

  // The role tab on the login screen must match the real account role.
  const acceptUser = useCallback(async (loggedIn, expectedRole) => {
    if (expectedRole && loggedIn.role !== expectedRole) {
      await authService.logout();
      throw new ApiError(
        `This is ${accountLabel[loggedIn.role]} account. Select the ${loggedIn.role} tab.`,
        403,
      );
    }

    setUser(loggedIn);
    return loggedIn;
  }, []);

  // Returns { twoFactorRequired, challenge } when an emailed code is needed next.
  const login = useCallback(
    async (credentials, expectedRole) => {
      const data = await authService.login(credentials);

      if (data.twoFactorRequired) {
        return data;
      }

      return acceptUser(data.user, expectedRole);
    },
    [acceptUser],
  );

  const verifyTwoFactor = useCallback(
    async (details, expectedRole) => {
      const { user: loggedIn } = await authService.verifyTwoFactor(details);

      return acceptUser(loggedIn, expectedRole);
    },
    [acceptUser],
  );

  const register = useCallback((data) => authService.register(data), []);

  const logout = useCallback(async () => {
    await authService.logout();
    setUser(null);
  }, []);

  const refreshUser = useCallback(async () => {
    const current = await authService.getCurrentUser();
    // Keep the same object when nothing changed, so pages don't reload for nothing.
    setUser((prev) => (JSON.stringify(prev) === JSON.stringify(current) ? prev : current));
  }, []);

  const value = useMemo(
    () => ({ user, loading, login, verifyTwoFactor, register, logout, refreshUser }),
    [user, loading, login, verifyTwoFactor, register, logout, refreshUser],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}
