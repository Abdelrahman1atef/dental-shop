import { useState, useEffect } from "react";
import { Workspace } from "./features/catalog/Workspace";
export function App() {
  const [ar, setAr] = useState(true);
  const [access, setAccess] = useState("");
  const [expired, setExpired] = useState(false);
  useEffect(() => {
    document.documentElement.dir = ar ? "rtl" : "ltr";
    document.documentElement.lang = ar ? "ar" : "en";
    document.title = ar ? "كيلان كير للموردين" : "KelanCare | Suppliers";
  }, [ar]);
  return (
    <>
      <header>
        <div className="container toolbar">
          <img src="/brand/kelancare-mark.svg" width="38" height="38" alt="" />
          <strong>KelanCare</strong>
          <span>{ar ? "الموردون" : "Suppliers"}</span>
          <button
            type="button"
            className="btn btn-secondary language"
            onClick={() => setAr(!ar)}
          >
            {ar ? "English" : "العربية"}
          </button>
          {access && (
            <button
              className="btn btn-secondary"
              onClick={() => {
                setAccess("");
                setExpired(false);
              }}
            >
              {ar ? "خروج" : "Sign out"}
            </button>
          )}
        </div>
      </header>
      <main className="container">
        {access ? (
          <Workspace
            ar={ar}
            access={access}
            onInvalid={() => {
              setAccess("");
              setExpired(true);
            }}
          />
        ) : (
          <section className="entry">
            <div className="intro">
              <img src="/brand/kelancare-mark.svg" width="82" alt="" />
              <h1>
                {ar ? "منتجاتك في متجر كيلان كير" : "Supply the KelanCare shop"}
              </h1>
              <p>
                {ar
                  ? "أرسل بيانات المنتج وتابع حالة المراجعة. يتولى فريق المتجر التسعير والنشر."
                  : "Send product details and track each review. The shop handles pricing and publication."}
              </p>
            </div>
            <form
              className="login"
              onSubmit={(e) => {
                e.preventDefault();
                setAccess(
                  String(new FormData(e.currentTarget).get("access")).trim(),
                );
                setExpired(false);
              }}
            >
              <h2>{ar ? "دخول المورد" : "Supplier sign-in"}</h2>
              <label>
                {ar ? "مفتاح الدخول" : "Access key"}
                <input
                  className="input"
                  type="password"
                  name="access"
                  pattern="[0-9a-f]{64}"
                  dir="ltr"
                  autoComplete="off"
                  required
                />
              </label>
              <p>
                {ar
                  ? "استخدم المفتاح الذي أرسله لك مسؤول المتجر."
                  : "Use the key issued by the shop administrator."}
              </p>
              {expired && (
                <p role="alert">
                  {ar
                    ? "المفتاح غير صالح أو تم إلغاؤه."
                    : "This key is invalid or has been revoked."}
                </p>
              )}
              <button className="btn btn-primary btn-lg">
                {ar ? "تسجيل الدخول" : "Sign in"}
              </button>
            </form>
          </section>
        )}
      </main>
    </>
  );
}
