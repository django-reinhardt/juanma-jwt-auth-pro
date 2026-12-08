import React from "react";
import { AbsoluteFill, Easing, interpolate, useCurrentFrame } from "remotion";

const ink = "#1c2b33";
const muted = "#495057";

const lanes = {
  client: { x: 16, y: 78, w: 228, h: 312 },
  plugin: { x: 268, y: 78, w: 276, h: 312 },
  db: { x: 566, y: 78, w: 218, h: 312 },
};

const homes = {
  jwt: { x: 130, y: 176 },
  cookie: { x: 130, y: 248 },
  plugin: { x: 406, y: 214 },
  ghost: { x: 210, y: 336 },
};

const steps = [
  { at: 0, kicker: "1 · Login", title: "POST /jwt/v1/token" },
  { at: 86, kicker: "2 · Tokens issued", title: "HS256 access JWT and HttpOnly cookie" },
  { at: 176, kicker: "3 · Authenticated request", title: "Authorization: Bearer" },
  { at: 286, kicker: "4 · Access token expires", title: "exp has passed" },
  { at: 366, kicker: "5 · Refresh rotation", title: "Old refresh revoked, new cookie issued" },
  { at: 540, kicker: "6 · Refresh reused", title: "401 invalid_refresh_token" },
  { at: 650, kicker: "7 · Admin revoke", title: "Refresh fails. Access JWT stays valid until exp." },
  { at: 840, kicker: "8 · Logout", title: "POST /jwt/v1/logout returns 200" },
];

function clamp(frame: number, from: number, to: number, start: number, end: number) {
  return interpolate(frame, [from, to], [start, end], {
    extrapolateLeft: "clamp",
    extrapolateRight: "clamp",
    easing: Easing.inOut(Easing.cubic),
  });
}

function fade(frame: number, from: number, to: number) {
  return interpolate(frame, [from, to], [0, 1], { extrapolateLeft: "clamp", extrapolateRight: "clamp" });
}

function between(frame: number, from: number, to: number) {
  return frame >= from && frame < to;
}

function move(frame: number, from: number, to: number, a: { x: number; y: number }, b: { x: number; y: number }) {
  const t = interpolate(frame, [from, to], [0, 1], {
    extrapolateLeft: "clamp",
    extrapolateRight: "clamp",
    easing: Easing.inOut(Easing.cubic),
  });
  return {
    x: a.x + (b.x - a.x) * t,
    y: a.y + (b.y - a.y) * t - Math.sin(t * Math.PI) * 26,
  };
}

function stepAt(frame: number) {
  let current = steps[0];
  for (const step of steps) {
    if (frame >= step.at) current = step;
  }
  return current;
}

export const Lifecycle: React.FC = () => {
  const frame = useCurrentFrame();
  const step = stepAt(frame);
  const stepIndex = steps.findIndex((item) => item === step);

  const login = move(frame, 18, 78, homes.jwt, homes.plugin);
  const loginOpacity = between(frame, 8, 86) ? fade(frame, 8, 22) * (1 - fade(frame, 74, 86)) : 0;

  const jwtBorn = fade(frame, 90, 104);
  const jwtToClient = move(frame, 96, 150, homes.plugin, homes.jwt);
  const jwtTrip = move(frame, 196, 236, homes.jwt, homes.plugin);
  const jwtReturn = move(frame, 236, 272, homes.plugin, homes.jwt);
  const jwtPos = frame < 96 ? homes.plugin : frame < 196 ? jwtToClient : frame < 236 ? jwtTrip : frame < 286 ? jwtReturn : homes.jwt;
  const firstJwtOpacity = frame < 90 ? 0 : frame < 484 ? jwtBorn : 1 - fade(frame, 484, 516);
  const firstTimer = frame < 176 ? 1 : frame < 286 ? clamp(frame, 176, 286, 1, 0.62) : clamp(frame, 286, 356, 0.62, 0);

  const secondBorn = fade(frame, 484, 500);
  const secondFly = move(frame, 484, 528, homes.plugin, homes.jwt);
  const secondTrip = move(frame, 760, 796, homes.jwt, homes.plugin);
  const secondReturn = move(frame, 796, 832, homes.plugin, homes.jwt);
  const secondPos = frame < 760 ? secondFly : frame < 796 ? secondTrip : frame < 840 ? secondReturn : homes.jwt;
  const secondOpacity = frame < 484 ? 0 : secondBorn;
  const secondTimer = frame < 650 ? 1 : frame < 760 ? clamp(frame, 650, 760, 1, 0.55) : clamp(frame, 760, 832, 0.55, 0);

  const cookieBorn = fade(frame, 112, 128);
  const cookieFly = move(frame, 118, 168, homes.plugin, homes.cookie);
  const cookieRefresh = move(frame, 376, 414, homes.cookie, homes.plugin);
  const cookieOpacity = frame < 112 ? 0 : frame < 414 ? cookieBorn : frame < 444 ? 1 - fade(frame, 414, 440) : 0;

  const newCookieFly = move(frame, 444, 488, homes.plugin, homes.cookie);
  const newCookieRefresh = move(frame, 680, 716, homes.cookie, homes.plugin);
  const newCookieBack = move(frame, 716, 748, homes.plugin, homes.cookie);
  const newCookieLogout = move(frame, 850, 890, homes.cookie, homes.plugin);
  const newCookiePos = frame < 680 ? newCookieFly : frame < 716 ? newCookieRefresh : frame < 850 ? newCookieBack : newCookieLogout;
  const newCookieOpacity = frame < 444 ? 0 : frame < 890 ? fade(frame, 444, 458) : 1 - fade(frame, 876, 898);

  const ghostFly = move(frame, 552, 604, homes.ghost, homes.plugin);
  const ghostOpacity = between(frame, 540, 640) ? fade(frame, 540, 556) * (1 - fade(frame, 610, 638)) : 0;

  const showCheck = between(frame, 236, 286) || between(frame, 796, 836);
  const showExpireNote = between(frame, 340, 370);
  const reuseFlash = between(frame, 590, 640) ? fade(frame, 590, 604) * (1 - fade(frame, 622, 640)) : 0;
  const adminFlash = between(frame, 708, 752) ? fade(frame, 708, 720) * (1 - fade(frame, 736, 752)) : 0;
  const logoutOk = between(frame, 868, 900) ? fade(frame, 868, 882) : 0;
  const adminBadge = between(frame, 650, 730) ? fade(frame, 650, 666) : 0;

  const row1In = fade(frame, 124, 156);
  const row1Revoked = frame >= 410;
  const row2In = fade(frame, 480, 504);
  const row2Revoked = frame >= 672;

  return (
    <AbsoluteFill style={{ background: "#f8f9fa", color: ink, fontFamily: "Inter, Liberation Sans, sans-serif" }}>
      <div style={{ padding: "16px 28px 0" }}>
        <div style={{ fontSize: 13, fontWeight: 700, letterSpacing: 0.4, color: "#1864ab" }}>{step.kicker}</div>
        <div style={{ fontSize: 24, fontWeight: 750, marginTop: 2 }}>{step.title}</div>
      </div>

      <Lane box={lanes.client} fill="#e7f5ff" border="#1c7ed6" title="Client" detail="Browser / SPA · JWT in memory" />
      <Lane box={lanes.plugin} fill="#fff9db" border="#f08c00" title="Server · WordPress" detail="REST jwt/v1 · the plugin" />
      <div
        style={{
          position: "absolute",
          left: lanes.plugin.x + 14,
          top: lanes.plugin.y + 52,
          fontSize: 11,
          fontWeight: 700,
          color: "#c92a2a",
        }}
      >
        JMJAP_SECRET · wp-config.php
      </div>
      <div
        style={{
          position: "absolute",
          left: lanes.plugin.x + 14,
          top: lanes.plugin.y + 258,
          width: lanes.plugin.w - 28,
          background: "#d3f9d8",
          border: "2px solid #2f9e44",
          borderRadius: 10,
          padding: "6px 10px",
          fontSize: 12,
          fontWeight: 700,
          color: "#2b8a3e",
        }}
      >
        Toolkit inside the plugin
      </div>
      <Lane box={lanes.db} fill="#f1f3f5" border="#868e96" title="WordPress database" detail="{prefix}jwt_refresh_tokens" />
      <div style={{ position: "absolute", left: 236, top: 394, width: 48, textAlign: "center", fontSize: 11, fontWeight: 750, color: "#1864ab" }}>HTTPS</div>
      <div style={{ position: "absolute", left: 528, top: 394, width: 52, textAlign: "center", fontSize: 11, fontWeight: 750, color: "#495057" }}>to DB</div>

      <Sessions row1In={row1In} row1Revoked={row1Revoked} row2In={row2In} row2Revoked={row2Revoked} />

      <div style={{ position: "absolute", left: 248, top: 210, width: 20, height: 2, background: "#ced4da" }} />
      <div style={{ position: "absolute", left: 546, top: 210, width: 20, height: 2, background: "#ced4da" }} />

      {loginOpacity > 0 ? (
        <Pill x={login.x} y={login.y} opacity={loginOpacity} fill="#d0ebff" border="#1c7ed6" label="username + password" />
      ) : null}

      {firstJwtOpacity > 0.02 ? (
        <Token
          x={jwtPos.x}
          y={jwtPos.y - (frame >= 484 ? fade(frame, 484, 516) * 36 : 0)}
          opacity={firstJwtOpacity}
          kind="jwt"
          timer={firstTimer}
          expired={firstTimer <= 0.02}
          label={firstTimer <= 0.02 ? "access JWT expired" : "access JWT"}
        />
      ) : null}
      {secondOpacity > 0.02 ? (
        <Token
          x={secondPos.x}
          y={secondPos.y}
          opacity={secondOpacity}
          kind="jwt"
          timer={secondTimer}
          expired={secondTimer <= 0.02 && frame >= 832}
          label={secondTimer <= 0.02 && frame >= 832 ? "access JWT expired" : "access JWT"}
        />
      ) : null}

      {cookieOpacity > 0.02 ? (
        <Token x={frame < 376 ? cookieFly.x : cookieRefresh.x} y={frame < 376 ? cookieFly.y : cookieRefresh.y} opacity={cookieOpacity} kind="cookie" label="wp_jwt_refresh_token" strike={frame >= 410} />
      ) : null}
      {newCookieOpacity > 0.02 ? (
        <Token x={newCookiePos.x} y={newCookiePos.y} opacity={newCookieOpacity} kind="cookie" label={frame >= 876 ? "cookie cleared" : "wp_jwt_refresh_token"} fresh={frame >= 444 && frame < 540} />
      ) : null}
      {ghostOpacity > 0.02 ? (
        <Token x={ghostFly.x} y={ghostFly.y} opacity={ghostOpacity} kind="cookie" label="old refresh" strike fill="#ffe3e3" border="#e03131" />
      ) : null}

      {showCheck ? <Banner x={406} y={176} text="wp_set_current_user" fill="#d3f9d8" border="#2f9e44" /> : null}
      {showExpireNote ? <Banner x={130} y={108} text="exp passed" fill="#ffe3e3" border="#e03131" /> : null}
      {reuseFlash > 0 ? <Banner x={406} y={176} text="401 invalid_refresh_token" fill="#ffe3e3" border="#e03131" opacity={reuseFlash} /> : null}
      {adminFlash > 0 ? <Banner x={406} y={176} text="401 invalid_refresh_token" fill="#ffe3e3" border="#e03131" opacity={adminFlash} /> : null}
      {logoutOk > 0 ? <Banner x={406} y={176} text="200 Logout successful" fill="#d3f9d8" border="#2f9e44" opacity={logoutOk} /> : null}
      {adminBadge > 0 ? (
        <div style={{ position: "absolute", left: 590, top: 118, opacity: adminBadge, background: "#fff3bf", border: "2px solid #e67700", borderRadius: 999, padding: "4px 10px", fontSize: 12, fontWeight: 700 }}>
          Admin · Sessions
        </div>
      ) : null}

      <div style={{ position: "absolute", left: 28, right: 28, bottom: 14, display: "flex", gap: 8 }}>
        {steps.map((item, index) => (
          <div key={item.kicker} style={{ flex: 1, height: 6, borderRadius: 99, background: index <= stepIndex ? "#1c7ed6" : "#dee2e6" }} />
        ))}
      </div>
    </AbsoluteFill>
  );
};

const Lane: React.FC<{ box: { x: number; y: number; w: number; h: number }; fill: string; border: string; title: string; detail: string }> = ({ box, fill, border, title, detail }) => (
  <div style={{ position: "absolute", left: box.x, top: box.y, width: box.w, height: box.h, background: fill, border: `2px solid ${border}`, borderRadius: 16 }}>
    <div style={{ padding: "12px 14px 0", fontSize: 16, fontWeight: 750 }}>{title}</div>
    <div style={{ padding: "2px 14px 0", fontSize: 12, color: muted }}>{detail}</div>
  </div>
);

const Pill: React.FC<{ x: number; y: number; opacity?: number; fill: string; border: string; label: string }> = ({ x, y, opacity = 1, fill, border, label }) => (
  <div
    style={{
      position: "absolute",
      left: x,
      top: y,
      transform: "translate(-50%, -50%)",
      opacity,
      background: fill,
      border: `2px solid ${border}`,
      borderRadius: 999,
      padding: "6px 12px",
      fontSize: 13,
      fontWeight: 700,
      boxShadow: "0 8px 18px rgba(28,43,51,0.12)",
      whiteSpace: "nowrap",
    }}
  >
    {label}
  </div>
);

const Token: React.FC<{
  x: number;
  y: number;
  opacity?: number;
  kind: "jwt" | "cookie";
  label: string;
  timer?: number;
  expired?: boolean;
  strike?: boolean;
  fresh?: boolean;
  fill?: string;
  border?: string;
}> = ({ x, y, opacity = 1, kind, label, timer, expired, strike, fresh, fill, border }) => {
  const palette = expired
    ? { fill: "#ffe3e3", border: "#e03131" }
    : fresh
      ? { fill: "#d3f9d8", border: "#2f9e44" }
      : kind === "jwt"
        ? { fill: fill ?? "#e7f5ff", border: border ?? "#1c7ed6" }
        : { fill: fill ?? "#fff9db", border: border ?? "#f08c00" };
  return (
    <div
      style={{
        position: "absolute",
        left: x,
        top: y,
        transform: "translate(-50%, -50%)",
        opacity,
        background: palette.fill,
        border: `2px solid ${palette.border}`,
        borderRadius: 14,
        padding: "7px 10px",
        display: "flex",
        alignItems: "center",
        gap: 8,
        fontSize: 13,
        fontWeight: 700,
        boxShadow: "0 8px 18px rgba(28,43,51,0.12)",
        whiteSpace: "nowrap",
      }}
    >
      {kind === "jwt" && timer !== undefined ? <Ring progress={Math.max(timer, 0)} /> : null}
      <span style={{ display: "flex", flexDirection: "column", lineHeight: 1.15 }}>
        {kind === "cookie" ? <span style={{ fontSize: 10, letterSpacing: 0.3, color: muted }}>HttpOnly</span> : null}
        <span style={{ textDecoration: strike ? "line-through" : "none", color: strike || expired ? "#c92a2a" : ink }}>{label}</span>
      </span>
    </div>
  );
};

const Ring: React.FC<{ progress: number }> = ({ progress }) => {
  const r = 8;
  const c = 2 * Math.PI * r;
  const color = progress > 0.18 ? "#2f9e44" : "#e03131";
  return (
    <svg width="20" height="20" viewBox="0 0 20 20">
      <circle cx="10" cy="10" r={r} stroke="#dee2e6" strokeWidth="3" fill="none" />
      <circle
        cx="10"
        cy="10"
        r={r}
        stroke={color}
        strokeWidth="3"
        fill="none"
        strokeDasharray={`${c * progress} ${c}`}
        strokeLinecap="round"
        transform="rotate(-90 10 10)"
      />
    </svg>
  );
};

const Banner: React.FC<{ x: number; y: number; text: string; fill: string; border: string; opacity?: number }> = ({ x, y, text, fill, border, opacity = 1 }) => (
  <div
    style={{
      position: "absolute",
      left: x,
      top: y,
      transform: "translate(-50%, -50%)",
      opacity,
      background: fill,
      border: `2px solid ${border}`,
      color: ink,
      borderRadius: 10,
      padding: "6px 10px",
      fontSize: 13,
      fontWeight: 750,
      whiteSpace: "nowrap",
    }}
  >
    {text}
  </div>
);

const Row: React.FC<{ id: string; status: string; revoked: boolean; opacity: number }> = ({ id, status, revoked, opacity }) => (
  <div
    style={{
      display: "grid",
      gridTemplateColumns: "28px 1fr",
      alignItems: "center",
      marginBottom: 6,
      opacity,
      background: revoked ? "#ffe3e3" : "#d3f9d8",
      border: `2px solid ${revoked ? "#e03131" : "#2f9e44"}`,
      borderRadius: 8,
      padding: "6px 8px",
      fontSize: 13,
      fontWeight: 700,
      color: revoked ? "#c92a2a" : "#2b8a3e",
      textDecoration: revoked ? "line-through" : "none",
    }}
  >
    <span>{id}</span>
    <span>{status}</span>
  </div>
);

const Sessions: React.FC<{ row1In: number; row1Revoked: boolean; row2In: number; row2Revoked: boolean }> = ({ row1In, row1Revoked, row2In, row2Revoked }) => (
  <div style={{ position: "absolute", left: lanes.db.x + 12, top: lanes.db.y + 72, width: lanes.db.w - 24 }}>
    <div style={{ display: "grid", gridTemplateColumns: "28px 1fr", fontSize: 11, color: muted, marginBottom: 6 }}>
      <span>id</span>
      <span>status</span>
    </div>
    <Row id="1" status={row1Revoked ? "revoked" : "active"} revoked={row1Revoked} opacity={row1In} />
    <Row id="2" status={row2Revoked ? "revoked" : "active"} revoked={row2Revoked} opacity={row2In} />
  </div>
);
