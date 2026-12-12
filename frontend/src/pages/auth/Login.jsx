import { useCallback, useState } from "react";
import ForgotPasswordModal from "../../components/ForgotPasswordModal";
import { Link, useLocation, useNavigate } from "react-router-dom";
import Button from "../../components/Button";
import FormField from "../../components/FormField";
import RoleTabs from "../../components/RoleTabs";
import { useAuth } from "../../hooks/useAuth";
import { resendVerificationEmail } from "../../services/authService";
import AuthLayout from "../../layouts/AuthLayout";
import { firstErrors } from "../../utils/apiErrors";
import { homePath } from "../../utils/roles";
import { isValidEmail } from "../../utils/validators";

const art = (
  <>
    <h1 className="art-title">
      Simple attendance.
      <br />
      Smarter events.
    </h1>
    <p className="art-sub">
      A unified campus platform for event registration, QR attendance in/out, organizer management,
      and administration.
    </p>

    <div className="art-card">
      <div className="art-card__row">
        <b>Today's campus attendance</b>
        <span>Updated just now</span>
      </div>
      <div className="art-card__body">
        <div>
          <div className="art-card__number">1,284</div>
          <div className="art-card__label">check-ins</div>
        </div>
        <div className="art-bar">
          <div className="art-bar__track">
            <span className="art-bar__fill" />
          </div>
          <div className="art-bar__label">82% of registered attendees</div>
        </div>
      </div>
    </div>
  </>
);

export default function Login() {
  const navigate = useNavigate();
  const location = useLocation();
  const { login, verifyTwoFactor } = useAuth();

  const [role, setRole] = useState("student");
  const [form, setForm] = useState({ email: "", password: "", remember: false });
  const [errors, setErrors] = useState({});
  const [submitting, setSubmitting] = useState(false);
  const [challenge, setChallenge] = useState(null);
  const [code, setCode] = useState("");
  const [showForgot, setShowForgot] = useState(false);
  const closeForgot = useCallback(() => setShowForgot(false), []);
  const [unverified, setUnverified] = useState(false);
  const [resending, setResending] = useState(false);
  const [resent, setResent] = useState(false);
  const verified = new URLSearchParams(location.search).get("verified");

  function handleChange(event) {
    const { name, value, type, checked } = event.target;
    setForm((prev) => ({ ...prev, [name]: type === "checkbox" ? checked : value }));
    setErrors((prev) => ({ ...prev, [name]: undefined, form: undefined }));
  }

  function validate() {
    const next = {};
    if (!form.email.trim()) next.email = "Email is required.";
    else if (!isValidEmail(form.email)) next.email = "Enter a valid email address.";
    if (!form.password) next.password = "Password is required.";
    return next;
  }

  function finishLogin(user) {
    const returnTo = location.state?.from;
    const isAttendanceDestination =
      returnTo?.pathname?.startsWith("/check-in/") || returnTo?.pathname?.startsWith("/check-out/");

    navigate(
      isAttendanceDestination
        ? {
            pathname: returnTo.pathname,
            search: returnTo.search ?? "",
            hash: returnTo.hash ?? "",
          }
        : homePath(user.role),
      { replace: true },
    );
  }

  async function handleSubmit(event) {
    event.preventDefault();
    const next = validate();
    setErrors(next);
    if (Object.keys(next).length > 0) return;

    setSubmitting(true);
    setUnverified(false);
    setResent(false);
    try {
      const result = await login(
        { email: form.email, password: form.password, remember: form.remember },
        role,
      );

      // Admins with two-factor on must enter the emailed code next.
      if (result.twoFactorRequired) {
        setChallenge(result.challenge);
        setCode("");
        return;
      }

      finishLogin(result);
    } catch (error) {
      setUnverified(error.code === "email_not_verified");
      setErrors({
        ...firstErrors(error.errors),
        form: error.status === 422 ? undefined : error.message,
      });
    } finally {
      setSubmitting(false);
    }
  }

  async function handleResend() {
    setResending(true);
    try {
      await resendVerificationEmail(form.email);
      setResent(true);
    } catch (error) {
      setErrors({ form: error.message });
    } finally {
      setResending(false);
    }
  }

  async function handleCodeSubmit(event) {
    event.preventDefault();

    if (!/^\d{6}$/.test(code.trim())) {
      setErrors({ code: "Enter the 6-digit code." });
      return;
    }

    setErrors({});
    setSubmitting(true);
    try {
      const user = await verifyTwoFactor({ challenge, code, remember: form.remember }, role);
      finishLogin(user);
    } catch (error) {
      setErrors({ form: error.message });
    } finally {
      setSubmitting(false);
    }
  }

  function backToLogin() {
    setChallenge(null);
    setCode("");
    setErrors({});
  }

  if (challenge) {
    return (
      <AuthLayout art={art} showLogo>
        <h2 className="auth__title">Check your email</h2>
        <p className="auth__lead">Enter the 6-digit login code we sent to your school email.</p>

        <form className="auth__form" onSubmit={handleCodeSubmit} noValidate>
          <FormField
            id="code"
            name="code"
            type="text"
            label="Login code"
            placeholder="123456"
            value={code}
            onChange={(event) => {
              setCode(event.target.value);
              setErrors({});
            }}
            error={errors.code}
            autoComplete="one-time-code"
            inputMode="numeric"
            maxLength={6}
          />

          {errors.form && <p className="auth__form-error">{errors.form}</p>}

          <Button type="submit" size="lg" className="btn--block" disabled={submitting}>
            {submitting ? "Verifying..." : "Verify and log in"}
          </Button>
        </form>

        <p className="auth__foot">
          <button type="button" className="auth__link-btn" onClick={backToLogin}>
            Back to log in
          </button>
        </p>
      </AuthLayout>
    );
  }

  return (
    <AuthLayout art={art} showLogo>
      <h2 className="auth__title">Welcome back</h2>
      <p className="auth__lead">Log in to manage your attendance and events.</p>

      {location.state?.registered && (
        <p className="auth__notice">
          Account created. Check your email for a link to verify it, then log in.
        </p>
      )}
      {verified === "1" && <p className="auth__notice">Email verified. You can now log in.</p>}
      {verified === "invalid" && (
        <p className="auth__form-error">
          That verification link is invalid or has expired. Log in to get a new one.
        </p>
      )}

      <RoleTabs value={role} onChange={setRole} />

      <form className="auth__form" onSubmit={handleSubmit} noValidate>
        <FormField
          id="email"
          name="email"
          type="email"
          label="School Gmail"
          placeholder="student@usjr.edu.ph"
          value={form.email}
          onChange={handleChange}
          error={errors.email}
          autoComplete="email"
        />
        <FormField
          id="password"
          name="password"
          type="password"
          label="Password"
          placeholder="Enter your password"
          value={form.password}
          onChange={handleChange}
          error={errors.password}
          autoComplete="current-password"
        />

        <div className="auth__meta">
          <label className="auth__check">
            <input
              type="checkbox"
              name="remember"
              checked={form.remember}
              onChange={handleChange}
            />
            Remember me
          </label>
          <button type="button" className="auth__link-btn" onClick={() => setShowForgot(true)}>
            Forgot password?
          </button>
        </div>

        {errors.form && <p className="auth__form-error">{errors.form}</p>}

        {unverified && !resent && (
          <button
            type="button"
            className="auth__link-btn"
            onClick={handleResend}
            disabled={resending}
          >
            {resending ? "Sending..." : "Resend verification email"}
          </button>
        )}
        {resent && (
          <p className="auth__notice">
            If that account still needs verifying, we sent a new link. Check your email.
          </p>
        )}

        <Button type="submit" size="lg" className="btn--block" disabled={submitting}>
          {submitting ? "Logging in..." : "Log in to Attendly"}
        </Button>
      </form>

      <p className="auth__foot">
        New to Attendly? <Link to="/register">Create an account</Link>
      </p>
      {showForgot && <ForgotPasswordModal initialEmail={form.email} onClose={closeForgot} />}
    </AuthLayout>
  );
}
