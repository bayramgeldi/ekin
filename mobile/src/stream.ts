/** Server-sent events from the API, as plain logic so it can be tested without React Native. */

export type StreamEvent =
  | { type: "delta"; text: string }
  | { type: "error"; message: string }
  | ({ type: "done" } & Record<string, unknown>);

/**
 * Pull every complete event out of the text received so far. An event is one `data: {json}` line ended by a blank line, so
 * anything after the last blank line is a partial event: it is returned as `rest` to be joined with the next chunk.
 */
export function parseSse(buffer: string): { events: StreamEvent[]; rest: string } {
  const normalised = buffer.replace(/\r\n/g, "\n");
  const cut = normalised.lastIndexOf("\n\n");
  if (cut === -1) return { events: [], rest: normalised };
  const events: StreamEvent[] = [];
  for (const block of normalised.slice(0, cut).split("\n\n")) {
    const line = block.split("\n").find((l) => l.startsWith("data:"));
    if (!line) continue;
    try {
      const event = JSON.parse(line.slice(5).trim());
      if (event && typeof event.type === "string") events.push(event);
    } catch {
      // A malformed event is skipped rather than ending the stream.
    }
  }
  return { events, rest: normalised.slice(cut + 2) };
}

/** Accumulates streamed text, so the screen can show the answer growing and replace it with the final one. */
export function appendDelta(current: string, event: StreamEvent): string {
  return event.type === "delta" ? current + event.text : current;
}

/** Models like to answer in markdown; the app shows plain text, so drop the markers (bold, headings) and turn list stars into bullets. */
export function plainText(text: string): string {
  return text
    .replace(/\*\*|__/g, "")
    .replace(/^\s{0,3}#{1,6}\s+/gm, "")
    .replace(/^(\s*)[*-]\s+/gm, "$1• ");
}
