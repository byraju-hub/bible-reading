export class ApiError extends Error {
  constructor(message, status, code) {
    super(message);
    this.status = status;
    this.code = code;
  }
}

let onUnauthorized = () => {};
export function setUnauthorized(fn) { onUnauthorized = fn; }

async function request(method, path, { query, body } = {}) {
  const params = new URLSearchParams({ r: path, ...query });
  let res;
  try {
    res = await fetch(`api/index.php?${params}`, {
      method,
      credentials: 'same-origin',
      headers: method === 'GET' ? {} : { 'Content-Type': 'application/json', 'X-BR': '1' },
      body: method === 'GET' ? undefined : JSON.stringify(body ?? {}),
    });
  } catch {
    throw new ApiError('연결이 끊겼습니다. 인터넷을 확인해 주세요.', 0, 'offline');
  }
  let data;
  try { data = await res.json(); } catch { throw new ApiError('서버 응답을 읽지 못했습니다.', res.status, 'bad_response'); }
  if (!res.ok) {
    if (data.code === 'auth') onUnauthorized();
    throw new ApiError(data.error || '요청에 실패했습니다.', res.status, data.code);
  }
  return data;
}

export const get = (path, query) => request('GET', path, { query });
export const post = (path, body) => request('POST', path, { body });
