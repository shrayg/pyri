/***************************************************************************
 *   Copyright (C) 2008 by Ely Levy <elylevy@cs.huji.ac.il>                *
 *                                                                         *
 *   This program is free software; you can redistribute it and/or modify  *
 *   it under the terms of the GNU General Public License as published by  *
 *   the Free Software Foundation; either version 2 of the License, or     *
 *   (at your option) any later version.                                   *
 ***************************************************************************/

#include "converter.h"

#include <KLocalizedString>

#include <QApplication>
#include <QDir>
#include <QTextDocument>

#include "debug_epub.h"

using namespace Epub;

Converter::Converter()
{
}

Converter::~Converter()
{
}

QTextDocument *Converter::convert(const QString &fileName)
{
    EpubDocument *mDocument = nullptr;

    mDocument = epub_open(fileName.toLocal8Bit().constData(), 1);
    if (!mDocument) {
        emit error(i18n("Error while opening the EPub document."), -1);
        return nullptr;
    }

    if (epub_get_ocf_file(mDocument) < 1) {
        emit error(i18n("Could not find Epub Document Content"), -2);
        epub_close(mDocument);
        return nullptr;
    }

    struct eiterator *iter;

    QTextDocument *textDocument = new QTextDocument;

    QString html = QStringLiteral("<?xml version=\"1.0\" encoding=\"UTF-8\"?>");
    html += QLatin1String("<!DOCTYPE html PUBLIC \"-//W3C//DTD XHTML 1.1//EN\" \"http://www.w3.org/TR/xhtml11/DTD/xhtml11.dtd\">");
    html += QLatin1String("<html xmlns=\"http://www.w3.org/1999/xhtml\"><head><title></title></head><body>");

    if ((iter = epub_get_iterator(mDocument, EITERATOR_NAVMAP, 0)) == NULL) {
        if ((iter = epub_get_iterator(mDocument, EITERATOR_GUIDE, 0)) == NULL) {
            // we're in trouble, no toc and no guide, try the spine
            if ((iter = epub_get_iterator(mDocument, EITERATOR_SPINE, 0)) == NULL) {
                emit error(i18n("Could not read the EPUB document"), -1);
                epub_close(mDocument);
                return nullptr;
            }
        }
    }

    QString link = QString::fromUtf8(epub_it_get_curr_url(iter));
    do {
        _handle_anchors(mDocument, textDocument, &html, link);

        link = QString::fromUtf8(epub_it_get_curr_url(iter));
    } while (epub_it_get_next(iter));

    html += QLatin1String("</body></html>");
    // apply any links with link references
    // apply any content with content references

    // replace content
    html = replaceLinks(html);
    setDocument(html, textDocument);

    epub_free_iterator(iter);

    epub_close(mDocument);
    return textDocument;
}

void Converter::_handle_anchors(EpubDocument *mDocument, QTextDocument *textDocument, QString *html, const QString &link)
{
    Q_UNUSED(textDocument)

    char *linktext = NULL;
    linktext = epub_get_data(mDocument, link.toUtf8().constData());
    QString code(QString::fromUtf8(linktext));
    free(linktext);

    QString linkid = link;
    if (linkid.indexOf(QLatin1Char('#'))) {
        linkid = linkid.left(linkid.indexOf(QLatin1Char('#')));
    }
    
    // add a link target for each section
    QString sectionName = linkid.split(QDir::separator()).last();
    mSectionMap[sectionName] = textDocument->blockCount() + code.split(QLatin1Char('\n')).size();

    // search for local links
    QRegExp rx(QStringLiteral("<\\s*a\\s*(.*)\\s*href\\s*=\\s*\"(.*)\"\\s*[^>]*\\s*>([^<]*)"));
    rx.setMinimal(true);
    int pos = 0;
    while (pos >= 0) {
        pos = rx.indexIn(code, pos);
        if (pos > -1) {
            QString link_href = rx.cap(2);

            if (link_href.startsWith(QLatin1Char('#'))) {
                link_href.prepend(linkid);
            }

            QString new_string = QStringLiteral("<a name=\"%1\" href=\"%1\">%2").arg(link_href, rx.cap(3));

            code.replace(pos, rx.matchedLength(), new_string);

            Okular::BrowseAction *action = new Okular::BrowseAction(QUrl(link_href));

            QString linkname = rx.cap(3);

            if (!linkname.isEmpty()) {
                mLinkMap[link_href] = qMakePair(linkname, action);
            }

            pos += new_string.length();
        }
    }

    // replace sections with paragraph tags
    code.replace(QRegExp(QStringLiteral("<section.*>|</section>")), QStringLiteral(""));
    code.replace(QStringLiteral("<section>"), QString());

    // handle embedded videos
    rx = QRegExp(QStringLiteral("<video\\s*(.*)\\s*src\\s*=\\s*\"(.*)\"\\s*[^>]*\\s*>([^<]*)</video>"));
    rx.setMinimal(true);
    pos = 0;
    while (pos >= 0) {
        pos = rx.indexIn(code, pos);
        if (pos > -1) {
            QString video_href = rx.cap(2);
            if (!video_href.startsWith(QLatin1String("http"))) {
                video_href = QStringLiteral("%1%2").arg(linkid, video_href);
            }
            QString video_title = rx.cap(3);

            QString new_string = QStringLiteral("<a href=\"%1\">%2 Video</a>").arg(video_href, video_title);

            code.replace(pos, rx.matchedLength(), new_string);
            pos += new_string.length();

            Okular::BrowseAction *action = new Okular::BrowseAction(QUrl(video_href));
            mLinkMap[video_href] = qMakePair(video_title, action);
        }
    }

    // handle embedded audios
    rx = QRegExp(QStringLiteral("<audio\\s*(.*)\\s*src\\s*=\\s*\"(.*)\"\\s*[^>]*\\s*>([^<]*)</audio>"));
    rx.setMinimal(true);
    pos = 0;
    while (pos >= 0) {
        pos = rx.indexIn(code, pos);
        if (pos > -1) {
            QString audio_href = rx.cap(2);
            if (!audio_href.startsWith(QLatin1String("http"))) {
                audio_href = QStringLiteral("%1%2").arg(linkid, audio_href);
            }
            QString audio_title = rx.cap(3);

            QString new_string = QStringLiteral("<a href=\"%1\">%2 Audio</a>").arg(audio_href, audio_title);

            code.replace(pos, rx.matchedLength(), new_string);
            pos += new_string.length();

            Okular::BrowseAction *action = new Okular::BrowseAction(QUrl(audio_href));
            mLinkMap[audio_href] = qMakePair(audio_title, action);
        }
    }

    // convert SVG to image tag
    rx = QRegExp(QStringLiteral("<svg\\s*(.*)>[^<]*</svg>"));
    rx.setMinimal(true);
    pos = 0;
    while (pos >= 0) {
        pos = rx.indexIn(code, pos);
        if (pos > -1) {
            QString svg_tag = rx.cap(0);
            QString svg_defs = rx.cap(1);

            QRegExp image_rx(QStringLiteral("image\\s*(.*)\\s*href\\s*=\\s*\"(.*)\""));
            if (image_rx.indexIn(svg_tag) > -1) {
                QString image_path = image_rx.cap(2);
                if (!image_path.startsWith(QLatin1String("http"))) {
                    image_path = QStringLiteral("%1%2").arg(linkid, image_path);
                }
                QString new_string = QStringLiteral("<img src=\"%1\"/>").arg(image_path);

                code.replace(pos, rx.matchedLength(), new_string);
                pos += new_string.length();
            } else {
                pos += rx.matchedLength();
            }
        }
    }

    // fix internal image src tags
    rx = QRegExp(QStringLiteral("\\<img\\s*(.*)\\s*src\\s*=\\s*\"(.*)\"\\s*[^>]*\\s*\\>"));
    rx.setMinimal(true);
    pos = 0;
    while (pos >= 0) {
        pos = rx.indexIn(code, pos);
        if (pos > -1) {
            QString orig_path = rx.cap(2);
            QString img_path = orig_path;

            if (!img_path.startsWith(QLatin1String("http"))) {
                // try to build a link to local file
                if (!img_path.startsWith(QLatin1String("/"))) {
                    img_path = QStringLiteral("%1%2").arg(linkid.left(linkid.lastIndexOf(QLatin1Char('/'))), img_path);
                }
                code.replace(orig_path, img_path);
            }
            pos += rx.matchedLength();
        }
    }

    html->append(code);
}

QString Converter::replaceLinks(QString html)
{
    QMapIterator<QString, QPair<QString, Okular::Action *>> i(mLinkMap);
    while (i.hasNext()) {
        i.next();

        QString link = i.key();
        QPair<QString, Okular::Action *> linkData = i.value();

        // Replace placeholder text with link reference
        QRegExp linkPattern(QStringLiteral("<a name=\"%1\" href=\"%1\">([^<]*)</a>").arg(QRegExp::escape(link)));

        if (linkPattern.indexIn(html) != -1) {
            QString replacement = QStringLiteral("<a href=\"%1\">%2</a>").arg(link, linkData.first);
            html.replace(linkPattern, replacement);
        }
    }

    return html;
}

void Converter::setDocument(const QString &html, QTextDocument *textDocument)
{
    textDocument->setHtml(html);
}