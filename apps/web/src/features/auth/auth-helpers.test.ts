import { describe, expect, it } from "vitest";
import { oauthErrorMessage, safeNext } from "./auth-helpers";

describe("safeNext", () => {
  it("accepts internal paths", () => {
    expect(safeNext("/invite/abc")).toBe("/invite/abc");
  });

  it("rejects external and protocol-relative URLs", () => {
    expect(safeNext("https://example.com")).toBeNull();
    expect(safeNext("//example.com")).toBeNull();
    expect(safeNext(null)).toBeNull();
  });
});

describe("oauthErrorMessage", () => {
  it("explains known OAuth errors", () => {
    expect(oauthErrorMessage("oauth_email_unverified")).toContain("not verified");
    expect(oauthErrorMessage(null)).toBeNull();
  });
});
