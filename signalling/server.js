import { createServer } from 'http';
import { WebSocketServer } from 'ws';

const PORT = parseInt(process.env.SIGNAL_PORT || '4000', 10);
const VERIFY_URL = process.env.SIGNAL_VERIFY_URL || 'http://localhost/internal/signalling/token/consume';
const SERVICE_KEY = process.env.SIGNAL_SERVICE_KEY || 'change_me_service_key';
const ORIGIN_ALLOWLIST = (process.env.SIGNAL_ORIGINS || '').split(',').map((entry) => entry.trim()).filter(Boolean);

const server = createServer();
const wss = new WebSocketServer({ server });

const rooms = new Map();

if (SERVICE_KEY === 'change_me_service_key') {
  console.warn('[WARN] SIGNAL_SERVICE_KEY non impostata: usare un valore sicuro in produzione.');
}

function registerClient(sessionId, socket) {
  if (!rooms.has(sessionId)) {
    rooms.set(sessionId, new Set());
  }
  rooms.get(sessionId).add(socket);
}

function unregisterClient(sessionId, socket) {
  const peers = rooms.get(sessionId);
  if (!peers) {
    return;
  }
  peers.delete(socket);
  if (peers.size === 0) {
    rooms.delete(sessionId);
  }
}

async function verifyToken(token) {
  const response = await fetch(VERIFY_URL, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      'X-Service-Key': SERVICE_KEY,
    },
    body: JSON.stringify({ token }),
  });

  if (!response.ok) {
    throw new Error(`Token validation failed: ${response.status}`);
  }

  return response.json();
}

function send(socket, payload) {
  if (socket.readyState === socket.OPEN) {
    socket.send(JSON.stringify(payload));
  }
}

function broadcast(sessionId, originSocket, payload) {
  const peers = rooms.get(sessionId);
  if (!peers) {
    return;
  }

  for (const peer of peers) {
    if (peer !== originSocket && peer.readyState === peer.OPEN) {
      peer.send(JSON.stringify(payload));
    }
  }
}

function isOriginAllowed(origin) {
  if (ORIGIN_ALLOWLIST.length === 0) {
    return true;
  }
  return ORIGIN_ALLOWLIST.includes(origin);
}

wss.on('connection', async (socket, request) => {
  try {
    const { url, headers } = request;
    const origin = headers.origin || '';
    if (!isOriginAllowed(origin)) {
      socket.close(4403, 'Origin not allowed');
      return;
    }

    const query = new URL(url, 'http://localhost');
    const token = query.searchParams.get('token');

    if (!token) {
      socket.close(4401, 'Token required');
      return;
    }

  const validation = await verifyToken(token);
  const sessionId = validation.session_id;
  const userId = validation.user_id;
  const role = validation.role;
  const roomId = validation.room_id;

    socket.sessionId = sessionId;
    socket.userId = userId;
  socket.role = role;
  socket.roomId = roomId;
    registerClient(sessionId, socket);

  send(socket, { type: 'ready', sessionId, roomId, role });

    socket.on('message', (raw) => {
      try {
        const data = JSON.parse(raw.toString());
        if (!data || typeof data.type !== 'string') {
          return;
        }
        const payload = {
          type: data.type,
          payload: data.payload || {},
          sender: {
            id: userId,
            role,
          },
          roomId,
          timestamp: Date.now(),
        };
        broadcast(sessionId, socket, payload);
      } catch (error) {
        console.error('Message parse error', error);
      }
    });

    socket.on('close', () => {
      unregisterClient(sessionId, socket);
    });

    socket.on('error', (error) => {
      console.error('WebSocket error', error);
      socket.close(1011, 'Internal error');
    });
  } catch (error) {
    console.error('Connection error', error);
    socket.close(4500, 'Validation failed');
  }
});

server.listen(PORT, () => {
  console.log(`Signalling server listening on port ${PORT}`);
});
