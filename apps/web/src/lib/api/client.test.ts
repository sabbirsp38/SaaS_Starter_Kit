import { afterEach, describe, expect, it, vi } from "vitest";
import { api, ApiError } from "./client";

function jsonResponse(body: unknown, status = 200) {
  return new Response(JSON.stringify(body), {
    status,
    headers: { "Content-Type": "application/json" },
  });
}

afterEach(() => {
  document.cookie = "XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT";
});

describe("api client", () => {
  it("returns data and meta from successful responses", async () => {
    vi.spyOn(globalThis, "fetch").mockResolvedValue(
      jsonResponse({ data: [{ id: "1" }], meta: { per_page: 20, has_more: false } }),
    );

    const result = await api<{ id: string }[]>("/organizations/acme/projects");

    expect(result.data).toEqual([{ id: "1" }]);
    expect(result.meta.per_page).toBe(20);
    expect(fetch).toHaveBeenCalledWith("/api/v1/organizations/acme/projects", expect.objectContaining({ credentials: "include" }));
  });

  it("turns API errors into ApiError with code and field errors", async () => {
    vi.spyOn(globalThis, "fetch").mockResolvedValue(
      jsonResponse(
        { error: { code: "validation_failed", message: "The given data was invalid.", fields: { name: ["The name field is required."] } } },
        422,
      ),
    );

    await expect(api("/organizations/acme/projects")).rejects.toMatchObject({
      status: 422,
      code: "validation_failed",
      fields: { name: ["The name field is required."] },
    });
  });

  it("requests a CSRF cookie and sends the token on writes", async () => {
    const fetchMock = vi.spyOn(globalThis, "fetch").mockImplementation(async (input) => {
      if (String(input) === "/sanctum/csrf-cookie") {
        document.cookie = "XSRF-TOKEN=token%3D123";
        return new Response(null, { status: 204 });
      }
      return jsonResponse({ data: { ok: true }, meta: {} });
    });

    await api("/organizations", { method: "POST", body: { name: "Acme" } });

    expect(fetchMock).toHaveBeenCalledWith("/sanctum/csrf-cookie", expect.anything());
    const writeCall = fetchMock.mock.calls.find(([input]) => input === "/api/v1/organizations");
    const headers = (writeCall?.[1] as RequestInit).headers as Record<string, string>;
    expect(headers["X-XSRF-TOKEN"]).toBe("token=123");
  });

  it("adds query parameters and skips empty values", async () => {
    const fetchMock = vi.spyOn(globalThis, "fetch").mockResolvedValue(jsonResponse({ data: [], meta: {} }));

    await api("/projects", { query: { search: "launch", status: "", per_page: 50 } });

    expect(fetchMock.mock.calls[0][0]).toBe("/api/v1/projects?search=launch&per_page=50");
  });

  it("reports network failures", async () => {
    vi.spyOn(globalThis, "fetch").mockRejectedValue(new TypeError("Failed to fetch"));

    await expect(api("/me")).rejects.toBeInstanceOf(ApiError);
    await expect(api("/me")).rejects.toMatchObject({ code: "network_error" });
  });
});
