// Playwright serializes this callback into the browser, so it must be self-contained.
// Page and Frame supply a payload; Locator also supplies the matched element.
const evaluateValueInPage = async (targetOrPayload, locatorPayload) => {
  const { expression, arg } = locatorPayload ?? targetOrPayload;
  const text = expression.trim();
  const leadingTrivia = /^(?:\s|\/\*[\s\S]*?\*\/|\/\/[^\r\n\u2028\u2029]*)*/;
  const source = text.replace(leadingTrivia, '');
  let evaluate = () => globalThis.eval(text);

  // A standalone function declaration needs expression context. Compile first:
  // a script with several statements must still run once with script semantics.
  if (/^(?:async|function)\b/.test(source)) {
    try {
      evaluate = globalThis.Function(`return (${text.replace(/;\s*$/, '')}\n)`);
    } catch (error) {
      if (!(error instanceof SyntaxError)) throw error;
    }
  }

  const value = evaluate();
  if (typeof value === 'function') {
    // The completion value of an assignment, an IIFE, or a script can also be
    // a function. Invoke only a function whose source is the entire input,
    // allowing surrounding parentheses, comments, and a trailing semicolon.
    const functionSource = Function.prototype.toString.call(value);
    const offset = text.indexOf(functionSource);
    if (offset !== -1 && !/^class\b/.test(functionSource)) {
      const comments = /\/\*[\s\S]*?\*\/|\/\/[^\r\n\u2028\u2029]*/g;
      const before = text.slice(0, offset).replace(comments, '').replace(/\s/g, '');
      const after = text.slice(offset + functionSource.length).replace(comments, '').replace(/\s/g, '').replace(/;$/, '');
      if (/^\(*$/.test(before) && /^\)*$/.test(after) && before.length === after.length) {
        return await value(...(locatorPayload ? [targetOrPayload, arg] : [arg]));
      }
    }
  }

  return await value;
};

module.exports = { evaluateValueInPage };
