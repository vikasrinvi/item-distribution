"""A small classifier for questions without a clear sign. It learns from examples.txt at every start, in a moment.

The examples are written in the plain words of words.py, with NAME_... for names and TIME for periods, so that one example
stands for many questions. Add a line there and the assistant has learned it.
"""
import os

FILE = os.path.join(os.path.dirname(__file__), "..", "examples.txt")


def examples(path=FILE):
    kind, out = None, []
    with open(path, encoding="utf-8") as f:
        for line in f:
            line = line.strip()
            if line.startswith("[") and line.endswith("]"):
                kind = line[1:-1]
            elif line and not line.startswith("#"):
                out.append((kind, line))
    return out


class Classifier:
    ready = False

    def __init__(self):
        self.model = None

    def _learn(self):
        try:
            from sklearn.feature_extraction.text import TfidfVectorizer
            from sklearn.linear_model import LogisticRegression
            from sklearn.pipeline import make_pipeline, make_union
        except ImportError:
            return False
        # scikit-learn 1.14 knows only the newer name of the same setting
        import inspect
        import warnings
        warnings.filterwarnings("ignore")
        new = "alpha" in inspect.signature(LogisticRegression).parameters
        learner = LogisticRegression(**({"alpha": 1 / 30} if new else {"C": 30}), max_iter=400, class_weight="balanced")
        ex = examples()
        self.model = make_pipeline(make_union(TfidfVectorizer(ngram_range=(1, 3), token_pattern=r"\S+", sublinear_tf=True), TfidfVectorizer(analyzer="char_wb", ngram_range=(3, 5), sublinear_tf=True)), learner)
        self.model.fit([" " + t + " " for _, t in ex], [k for k, _ in ex])
        self.ready = True
        return True

    def guess(self, s: str):
        """(kind, how sure from 0 to 1)"""
        if self.model is None and not self._learn():
            return None, 0.0
        p = self.model.predict_proba([s])[0]
        i = p.argmax()
        return self.model.classes_[i], float(p[i])
