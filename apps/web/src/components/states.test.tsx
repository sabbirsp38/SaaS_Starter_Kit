import { describe, expect, it, vi } from "vitest";
import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { EmptyState, ErrorState, LoadingState, QueryState } from "./states";

describe("page states", () => {
  it("announces loading", () => {
    render(<LoadingState label="Loading projects…" />);
    expect(screen.getByRole("status")).toHaveTextContent("Loading projects…");
  });

  it("shows an empty state with an action", () => {
    render(<EmptyState title="No projects yet" description="Create one." action={<button>New project</button>} />);
    expect(screen.getByText("No projects yet")).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "New project" })).toBeInTheDocument();
  });

  it("lets the user retry after an error", async () => {
    const retry = vi.fn();
    render(<ErrorState error={new Error("Server unavailable")} onRetry={retry} />);
    expect(screen.getByRole("alert")).toHaveTextContent("Server unavailable");
    await userEvent.click(screen.getByRole("button", { name: "Try again" }));
    expect(retry).toHaveBeenCalledOnce();
  });

  it("renders query data, loading and empty states", () => {
    const { rerender } = render(
      <QueryState query={{ isPending: true, isError: false, error: null, data: undefined, refetch: vi.fn() }}>
        {(data: string[]) => <p>{data.join(",")}</p>}
      </QueryState>,
    );
    expect(screen.getByRole("status")).toBeInTheDocument();

    rerender(
      <QueryState
        query={{ isPending: false, isError: false, error: null, data: [] as string[], refetch: vi.fn() }}
        isEmpty={(data) => data.length === 0}
        empty={<p>Nothing here</p>}
      >
        {(data) => <p>{data.join(",")}</p>}
      </QueryState>,
    );
    expect(screen.getByText("Nothing here")).toBeInTheDocument();
  });
});
