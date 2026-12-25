// The only place that talks to the PHP backend.

const API = new URL("../../backend/api/", import.meta.url);

export class ApiError extends Error {
  constructor(message, { status = 0, code = "offline", fields = {} } = {}) {
    super(message);
    this.status = status;
    this.code = code;
    this.fields = fields;
  }
}

async function request(path, options) {
  let response;
  try {
    response = await fetch(new URL(path, API), options);
  } catch {
    throw new ApiError("The server could not be reached. Check your connection and try again.");
  }
  if (response.ok) return response;

  const { error } = await response.json().catch(() => ({}));
  throw new ApiError(error?.message ?? "The server did not answer correctly. Please try again.", {
    status: response.status,
    code: error?.code ?? "server_error",
    fields: error?.fields,
  });
}

async function json(path, options) {
  const response = await request(path, options);
  try {
    return await response.json();
  } catch {
    throw new ApiError("The server did not answer correctly. Is PHP running?", { code: "server_error" });
  }
}

export const api = {
  get: (path) => json(path),
  post: (path, body = {}) =>
    json(path, {
      method: "POST",
      headers: { "Content-Type": "application/json", "X-Requested-With": "sql-detective" },
      body: JSON.stringify(body),
    }),
  // FormData: the browser sets the content type itself.
  upload: (path, form) =>
    json(path, { method: "POST", headers: { "X-Requested-With": "sql-detective" }, body: form }),
  bytes: async (path) => new Uint8Array(await (await request(path)).arrayBuffer()),
};
