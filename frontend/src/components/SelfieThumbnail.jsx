import { useEffect, useState } from "react";
import { getAttendeeSelfie } from "../services/organizerService";

// The selfie endpoint needs the login token, so an <img> cannot request it
// directly. The image is downloaded through the API client and shown from memory.
export default function SelfieThumbnail({ registrationId, direction, name, onOpen }) {
  const [selfie, setSelfie] = useState({ url: "", failed: false });
  const label = direction === "in" ? "Check-in" : "Check-out";

  useEffect(() => {
    let cancelled = false;
    let objectUrl = "";

    getAttendeeSelfie(registrationId, direction)
      .then((url) => {
        if (cancelled) {
          URL.revokeObjectURL(url);
          return;
        }
        objectUrl = url;
        setSelfie({ url, failed: false });
      })
      .catch(() => {
        if (!cancelled) setSelfie({ url: "", failed: true });
      });

    return () => {
      cancelled = true;
      if (objectUrl) URL.revokeObjectURL(objectUrl);
    };
  }, [registrationId, direction]);

  if (selfie.failed) return <span>Unavailable</span>;
  if (!selfie.url) return <span>Loading…</span>;

  return (
    <button
      type="button"
      aria-label={`View attendance ${direction} selfie for ${name}`}
      onClick={() => onOpen(selfie.url)}
      style={{
        padding: 0,
        border: 0,
        borderRadius: 6,
        background: "transparent",
        cursor: "pointer",
      }}
    >
      <img
        src={selfie.url}
        alt={`${label} selfie`}
        style={{ display: "block", width: 42, height: 42, borderRadius: 6, objectFit: "cover" }}
      />
    </button>
  );
}
