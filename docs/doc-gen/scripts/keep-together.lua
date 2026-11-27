-- Controls page breaks around code blocks and headers.
--
-- Headers are never the last element on a page: Before a header (or a group of headers
-- directly following each other), enough space is reserved for the headers and the beginning
-- of the following content. If the space left on the page is not sufficient, the page break
-- takes place before the headers. LaTeX does not break the page between directly following
-- headers or between a header and the following paragraph on its own.
--
-- Short code blocks are wrapped in a minipage, so they are not split across pages.
-- Long code blocks are not wrapped, as a minipage cannot be split across pages: the
-- whole block would be moved to the next page and leave a large gap behind.

-- Code blocks up to this number of lines are kept on one page.
local MAX_UNBREAKABLE_LINES = 20

-- Space required by a header including the spacing around it, in lines.
local HEADER_LINES = 3

-- Space reserved for the content following the headers, in lines. Paragraphs are
-- estimated by their length; longer paragraphs may be split across pages.
local MIN_CONTENT_LINES = 3
local MAX_CONTENT_LINES = 8

-- Approximate number of characters fitting into one line of text.
local CHARS_PER_LINE = 90

-- Height of a code line relative to a line of text (code is set in a smaller font).
local CODE_LINE_FACTOR = 0.8

local function count_lines(text)
  local _, breaks = text:gsub('\n', '')
  return breaks + 1
end

local function text_lines(block)
  local text = pandoc.utils.stringify(block)
  return math.ceil((utf8.len(text) or #text) / CHARS_PER_LINE)
end

local function clamp(lines)
  return math.max(MIN_CONTENT_LINES, math.min(lines, MAX_CONTENT_LINES))
end

-- Estimates the space needed for the beginning of the block, in lines.
local function content_lines(block)
  if block.t == 'CodeBlock' then
    local lines = count_lines(block.text)
    if lines <= MAX_UNBREAKABLE_LINES then
      -- The whole block is kept on one page, so it has to fit completely.
      return math.ceil(lines * CODE_LINE_FACTOR) + 1
    end
    return MIN_CONTENT_LINES
  end
  if block.t == 'Para' or block.t == 'Plain' then
    return clamp(text_lines(block))
  end
  if (block.t == 'BulletList' or block.t == 'OrderedList') and #block.content > 0 then
    -- The first list item.
    return clamp(text_lines(pandoc.Div(block.content[1])))
  end
  return MIN_CONTENT_LINES
end

local function reserve_space_for_headers(doc)
  local blocks = doc.blocks
  local result = pandoc.List()
  local i = 1
  while i <= #blocks do
    if blocks[i].t == 'Header' then
      -- Index of the first block after the group of headers.
      local following = i
      while following <= #blocks and blocks[following].t == 'Header' do
        following = following + 1
      end
      local lines = (following - i) * HEADER_LINES
      if following <= #blocks then
        lines = lines + content_lines(blocks[following])
      end
      result:insert(pandoc.RawBlock('latex', string.format('\\needspace{%d\\baselineskip}', lines)))
      for k = i, following - 1 do
        result:insert(blocks[k])
      end
      i = following
    else
      result:insert(blocks[i])
      i = i + 1
    end
  end
  doc.blocks = result
  return doc
end

local function wrap_code_block(el)
  local spacing = pandoc.RawBlock('latex', '\\par\\addvspace{\\topskip}')
  if count_lines(el.text) > MAX_UNBREAKABLE_LINES then
    return { el, spacing }
  end
  return {
    pandoc.RawBlock('latex', '\\par\\noindent\\begin{minipage}{\\linewidth}'),
    el,
    pandoc.RawBlock('latex', '\\end{minipage}'),
    spacing,
  }
end

-- The headers are handled first, as the code blocks are replaced afterwards.
return {
  { Pandoc = reserve_space_for_headers },
  { CodeBlock = wrap_code_block },
}
