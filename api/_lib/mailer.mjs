import net from "node:net";
import tls from "node:tls";
import crypto from "node:crypto";
import { getConfig, cfgInt, appendTmpRecord } from "./store.mjs";

function cleanHeader(val) {
  return String(val || "").replace(/[\r\n\0]/g, "").trim();
}

function sendViaSmtp(cfg, fromEmail, fromName, toEmail, replyTo, subject, rawMimeBody, mimeHeaders) {
  const host = String(cfg.SMTP_HOST || "").trim();
  const port = cfgInt(cfg, "SMTP_PORT", 587);
  const user = String(cfg.SMTP_USER || "").trim();
  const pass = String(cfg.SMTP_PASS || "").trim();
  const enc = String(cfg.SMTP_ENCRYPTION || "tls").toLowerCase();

  return new Promise((resolve) => {
    let socket;
    let settled = false;
    const finish = (result) => {
      if (settled) return;
      settled = true;
      try {
        socket?.destroy();
      } catch {}
      resolve(result);
    };

    const readLineBlock = () =>
      new Promise((res, rej) => {
        let buf = "";
        const onData = (chunk) => {
          buf += chunk.toString("utf8");
          const lines = buf.split(/\r?\n/);
          for (let i = 0; i < lines.length - 1; i++) {
            const line = lines[i];
            if (/^\d{3}\s/.test(line)) {
              cleanup();
              res(buf);
              return;
            }
          }
        };
        const onErr = (err) => {
          cleanup();
          rej(err);
        };
        const onClose = () => {
          cleanup();
          rej(new Error("SMTP socket closed unexpectedly"));
        };
        const cleanup = () => {
          socket.off("data", onData);
          socket.off("error", onErr);
          socket.off("close", onClose);
        };
        socket.on("data", onData);
        socket.on("error", onErr);
        socket.on("close", onClose);
      });

    const cmd = async (line, expectedCodes) => {
      socket.write(`${line}\r\n`);
      const resp = await readLineBlock();
      const code = parseInt(resp.slice(0, 3), 10);
      if (!expectedCodes.includes(code)) {
        throw new Error(`SMTP error (${code}): ${resp.trim()}`);
      }
      return resp;
    };

    const runSession = async () => {
      const greet = await readLineBlock();
      if (parseInt(greet.slice(0, 3), 10) !== 220) {
        throw new Error(`SMTP greeting failed: ${greet.trim()}`);
      }
      await cmd("EHLO localhost", [250]);

      if (enc === "tls" && port !== 465) {
        await cmd("STARTTLS", [220]);
        socket = tls.connect({ socket, servername: host, rejectUnauthorized: true });
        await new Promise((res, rej) => {
          socket.once("secureConnect", res);
          socket.once("error", rej);
        });
        await cmd("EHLO localhost", [250]);
      }

      if (user && pass) {
        await cmd("AUTH LOGIN", [334]);
        await cmd(Buffer.from(user, "utf8").toString("base64"), [334]);
        await cmd(Buffer.from(pass, "utf8").toString("base64"), [235]);
      }

      await cmd(`MAIL FROM:<${fromEmail}>`, [250]);
      await cmd(`RCPT TO:<${toEmail}>`, [250, 251]);
      await cmd("DATA", [354]);

      const dateHdr = new Date().toUTCString();
      const fullMsg = [
        `Date: ${dateHdr}`,
        `From: ${fromName} <${fromEmail}>`,
        `To: <${toEmail}>`,
        replyTo ? `Reply-To: <${replyTo}>` : null,
        `Subject: ${subject}`,
        mimeHeaders.trimEnd(),
        "",
        rawMimeBody,
      ]
        .filter((x) => x !== null)
        .join("\r\n");

      const dotStuffed = fullMsg.replace(/\r?\n/g, "\n").replace(/^\./gm, "..").replace(/\n/g, "\r\n");
      socket.write(`${dotStuffed}\r\n.\r\n`);
      const endResp = await readLineBlock();
      if (parseInt(endResp.slice(0, 3), 10) !== 250) {
        throw new Error(`SMTP DATA rejected: ${endResp.trim()}`);
      }
      await cmd("QUIT", [221]).catch(() => {});
      finish({ ok: true, error: "" });
    };

    const timer = setTimeout(() => finish({ ok: false, error: "SMTP timeout" }), 10000);

    const onConnect = () => {
      runSession()
        .catch((err) => finish({ ok: false, error: err?.message || "SMTP failed" }))
        .finally(() => clearTimeout(timer));
    };

    if (enc === "ssl" || port === 465) {
      socket = tls.connect({ host, port, servername: host, rejectUnauthorized: true }, onConnect);
    } else {
      socket = net.createConnection({ host, port }, onConnect);
    }
    socket.on("error", (err) => {
      clearTimeout(timer);
      finish({ ok: false, error: err?.message || "SMTP connection error" });
    });
  });
}

export async function sendSiteEmail({ to, subject, htmlBody, textBody, replyTo = "" }) {
  const cfg = getConfig();
  const cleanTo = cleanHeader(to);
  const cleanSubject = cleanHeader(subject);
  const cleanReply = cleanHeader(replyTo);
  const fromEmail = cleanHeader(cfg.MAIL_FROM_EMAIL || "orders@indigoprints.co.zw");
  const fromName = cleanHeader(cfg.MAIL_FROM_NAME || "Indigo Prints Orders");

  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(cleanTo)) {
    return { ok: false, transport: "invalid_recipient", error: "Invalid recipient email." };
  }

  const boundary = `=_IndigoPrints_${crypto.randomBytes(8).toString("hex")}`;
  const mimeHeaders =
    `MIME-Version: 1.0\r\n` +
    `Content-Type: multipart/alternative; boundary="${boundary}"\r\n`;

  const rawMimeBody =
    `--${boundary}\r\n` +
    `Content-Type: text/plain; charset=UTF-8\r\n` +
    `Content-Transfer-Encoding: 8bit\r\n\r\n` +
    `${textBody}\r\n\r\n` +
    `--${boundary}\r\n` +
    `Content-Type: text/html; charset=UTF-8\r\n` +
    `Content-Transfer-Encoding: 8bit\r\n\r\n` +
    `${htmlBody}\r\n\r\n` +
    `--${boundary}--\r\n`;

  const smtpHost = String(cfg.SMTP_HOST || "").trim();
  let transport = "queued_cloud";
  let errorMsg = "";
  let sent = false;

  if (smtpHost) {
    const res = await sendViaSmtp(
      cfg,
      fromEmail,
      fromName,
      cleanTo,
      cleanReply,
      cleanSubject,
      rawMimeBody,
      mimeHeaders
    );
    if (res.ok) {
      sent = true;
      transport = "sent_smtp";
    } else {
      errorMsg = res.error;
    }
  } else {
    errorMsg = "SMTP_HOST not set in Vercel Environment Variables; order logged and ready for WhatsApp confirmation.";
  }

  appendTmpRecord("indigo_mail_log.json", {
    timestamp: new Date().toISOString(),
    to: cleanTo,
    reply_to: cleanReply,
    subject: cleanSubject,
    transport,
    error: errorMsg,
  });

  return { ok: sent, transport, error: errorMsg };
}
