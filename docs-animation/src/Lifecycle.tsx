import React from "react";
import { AbsoluteFill, interpolate, useCurrentFrame } from "remotion";

const colors = {
  client: "#a5d8ff",
  plugin: "#ffec99",
  toolkit: "#b2f2bb",
  database: "#e9ecef",
  secret: "#ffc9c9",
  ink: "#1c2b33",
};

const scenes = [
  { at: 0, title: "1. Login", detail: "POST /jwt/v1/token" },
  { at: 80, title: "2. Tokens issued", detail: "HS256 JWT and HttpOnly cookie" },
  { at: 160, title: "3. Authenticated request", detail: "Authorization: Bearer" },
  { at: 250, title: "4. Access token expires", detail: "exp has passed" },
  { at: 330, title: "5. Refresh rotation", detail: "POST /jwt/v1/refresh" },
  { at: 450, title: "6. Old refresh reused", detail: "401 invalid_refresh_token" },
  { at: 530, title: "7. Admin revoke", detail: "Refresh fails. Access JWT valid until exp." },
  { at: 610, title: "8. Logout", detail: "POST /jwt/v1/logout returns 200" },
];

function sceneAt(frame: number) {
  let current = scenes[0];
  for (const scene of scenes) {
    if (frame >= scene.at) current = scene;
  }
  return current;
}

export const Lifecycle: React.FC = () => {
  const frame = useCurrentFrame();
  const scene = sceneAt(frame);
  const showJwt = frame >= 80 && frame < 250 || frame >= 330 && frame < 610;
  const jwtFresh = frame >= 330 && frame < 450;
  const showCookie = frame >= 80 && frame < 610;
  const cookieNew = frame >= 330 && frame < 450;
  const cookieRejected = frame >= 450 && frame < 530;
  const refreshFails = frame >= 450 && frame < 610;
  const accessStillValid = frame >= 530 && frame < 610;

  const pulse = interpolate(frame % 30, [0, 15, 30], [1, 1.03, 1]);

  return (
    <AbsoluteFill style={{ background: "#ffffff", color: colors.ink, fontFamily: "Arial, sans-serif" }}>
      <div style={{ padding: "22px 32px 0", fontSize: 28, fontWeight: 700 }}>{scene.title}</div>
      <div style={{ padding: "6px 32px 0", fontSize: 18 }}>{scene.detail}</div>
      <div style={{ display: "flex", gap: 24, padding: 32 }}>
        <Card title="Client" fill={colors.client}>
          {frame < 80 ? <Line>username and password</Line> : null}
          {showJwt ? <Chip fill={accessStillValid ? colors.toolkit : colors.client} scale={pulse}>access JWT{jwtFresh ? " (new)" : ""}</Chip> : null}
          {frame >= 250 && frame < 330 ? <Line>access JWT expired</Line> : null}
          {showCookie ? (
            <Chip fill={cookieRejected ? colors.secret : colors.client}>
              {cookieNew ? "new " : cookieRejected ? "old " : ""}wp_jwt_refresh_token
            </Chip>
          ) : null}
          {frame >= 610 ? <Line>cookie cleared</Line> : null}
        </Card>
        <Card title="JuanMa_JWT_Auth_Pro" fill={colors.plugin}>
          {frame < 80 ? <Line>POST /jwt/v1/token</Line> : null}
          {frame >= 80 && frame < 160 ? <Line>iss wp-rest-auth-jwt, HS256</Line> : null}
          {frame >= 160 && frame < 250 ? <Line>wp_set_current_user</Line> : null}
          {frame >= 250 && frame < 330 ? <Line>401 until refresh</Line> : null}
          {frame >= 330 && frame < 450 ? <Line>old row is_revoked = 1</Line> : null}
          {refreshFails && frame < 530 ? <Line>401 invalid_refresh_token</Line> : null}
          {accessStillValid ? <Line>issued access JWT still valid until exp</Line> : null}
          {frame >= 610 ? <Line>200 Logout successful</Line> : null}
        </Card>
      </div>
    </AbsoluteFill>
  );
};

const Card: React.FC<{ title: string; fill: string; children: React.ReactNode }> = ({ title, fill, children }) => (
  <div style={{ flex: 1, background: fill, border: "3px solid #1c2b33", borderRadius: 16, padding: 18, minHeight: 230 }}>
    <div style={{ fontWeight: 700, marginBottom: 12, fontSize: 18 }}>{title}</div>
    {children}
  </div>
);

const Line: React.FC<{ children: React.ReactNode }> = ({ children }) => (
  <div style={{ fontSize: 18, marginBottom: 10 }}>{children}</div>
);

const Chip: React.FC<{ children: React.ReactNode; fill: string; scale?: number }> = ({ children, fill, scale = 1 }) => (
  <div style={{ display: "inline-block", background: fill, border: "2px solid #1c2b33", borderRadius: 999, padding: "6px 12px", marginBottom: 10, transform: `scale(${scale})` }}>
    {children}
  </div>
);
