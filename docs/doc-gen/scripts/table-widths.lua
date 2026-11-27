-- Ensures a minimum width for table columns.
--
-- If a line of a pipe table is longer than 72 characters, pandoc derives the relative
-- column widths from the number of dashes in the separator line. Narrow columns like
-- "Error Code" become too small, so their header breaks or overflows into the next column.
--
-- This filter widens each column so that its header and the longest word of its cells
-- fit into it. The required space is taken from the widest column.

-- Approximate number of characters fitting into one line of text.
local CHARS_PER_LINE = 90

-- Additional characters per column for the cell padding.
local PADDING_CHARS = 3

-- A column never claims more than this share of the line, even for long words.
local MAX_MIN_WIDTH = 0.3

local function text_length(text)
  return utf8.len(text) or #text
end

local function longest_word(text)
  local longest = 0
  for word in text:gmatch('%S+') do
    longest = math.max(longest, text_length(word))
  end
  return longest
end

local function to_width(chars)
  return math.min((chars + PADDING_CHARS) / CHARS_PER_LINE, MAX_MIN_WIDTH)
end

function Table(el)
  -- Requires the table structure of pandoc 2.10 or newer.
  if el.colspecs == nil then
    return nil
  end

  local count = #el.colspecs
  local widths = {}
  local minWidths = {}
  for i, spec in ipairs(el.colspecs) do
    if type(spec[2]) ~= 'number' then
      -- Default widths: pandoc lays out the table itself.
      return nil
    end
    widths[i] = spec[2]
    minWidths[i] = 0
  end

  local function collect(rows, isHeader)
    for _, row in ipairs(rows) do
      for i, cell in ipairs(row.cells) do
        if i <= count then
          local text = pandoc.utils.stringify(cell.contents)
          -- The header should not break at all, the cells only within words.
          local chars = isHeader and text_length(text) or longest_word(text)
          minWidths[i] = math.max(minWidths[i], to_width(chars))
        end
      end
    end
  end
  collect(el.head.rows, true)
  for _, body in ipairs(el.bodies) do
    collect(body.body, false)
  end

  local extra = 0
  for i = 1, count do
    if widths[i] < minWidths[i] then
      extra = extra + (minWidths[i] - widths[i])
      widths[i] = minWidths[i]
    end
  end
  if extra == 0 then
    return nil
  end

  local widest = 1
  for i = 2, count do
    if widths[i] > widths[widest] then
      widest = i
    end
  end
  widths[widest] = widths[widest] - extra

  for i = 1, count do
    el.colspecs[i] = { el.colspecs[i][1], widths[i] }
  end
  return el
end
